<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\ServerEntity;
use App\Service\ServerApiTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:server:token is how an operator gets the token for a game server:
 * it is shown once, at the moment it is issued.
 */
final class ServerTokenCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->tester = new CommandTester((new Application($kernel))->find('app:server:token'));
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testIssuesATokenForTheServerWithThatId(): void
    {
        $server = $this->persistServer();

        $status = $this->tester->execute(['server' => (string) $server->id]);

        self::assertSame(Command::SUCCESS, $status);
        $token = $this->tokenIn($this->tester->getDisplay());
        self::assertSame($server, $this->tokenService()->findServer($token));
    }

    public function testFindsTheServerByNameToo(): void
    {
        $server = $this->persistServer();

        $this->tester->execute(['server' => $server->name]);

        self::assertSame($server, $this->tokenService()->findServer($this->tokenIn($this->tester->getDisplay())));
    }

    public function testUnknownServerFails(): void
    {
        $status = $this->tester->execute(['server' => 'no-such-server-' . bin2hex(random_bytes(4))]);

        self::assertSame(Command::FAILURE, $status);
        self::assertDoesNotMatchRegularExpression('/[0-9a-f]{64}/', $this->tester->getDisplay());
    }

    public function testRevokeTakesTheTokenAway(): void
    {
        $server = $this->persistServer();
        $token = $this->tokenService()->issue($server);

        $status = $this->tester->execute(['server' => (string) $server->id, '--revoke' => true]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertNull($this->tokenService()->findServer($token));
        self::assertDoesNotMatchRegularExpression('/[0-9a-f]{64}/', $this->tester->getDisplay());
    }

    /**
     * Before a league moves, its new website has no servers yet, and gets its
     * data only on the moving day. The operators need their token earlier.
     */
    public function testATokenHandedOutBeforeTheMoveWorks(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['--prepare' => true]));
        self::assertSame(1, preg_match('/^ *(?<token>[0-9a-f]{64})$.*^ *(?<hash>sha256:[0-9a-f]{64})$/ms', $this->tester->getDisplay(), $matches));
        ['token' => $token, 'hash' => $hash] = $matches;
        self::assertNull($this->tokenService()->findServer($token));

        $server = $this->persistServer();
        $status = $this->tester->execute(['server' => $server->name, '--hash' => $hash]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame($server, $this->tokenService()->findServer($token));
    }

    /**
     * Both have 64 characters and stand next to each other. Taken for the hash, the
     * token would lock the server out while the command says that all is well.
     */
    public function testATokenInPlaceOfItsHashIsRefused(): void
    {
        $server = $this->persistServer();

        $status = $this->tester->execute(['server' => $server->name, '--hash' => bin2hex(random_bytes(32))]);

        self::assertSame(Command::FAILURE, $status);
        self::assertFalse($this->tokenService()->hasToken($server));
    }

    public function testTheSameHashAgainStopsNoToken(): void
    {
        $server = $this->persistServer();
        $hash = 'sha256:' . hash('sha256', $token = bin2hex(random_bytes(32)));
        $this->tester->execute(['server' => $server->name, '--hash' => $hash]);

        $this->tester->execute(['server' => $server->name, '--hash' => $hash]);

        self::assertStringNotContainsString('stops working', $this->tester->getDisplay());
        self::assertSame($server, $this->tokenService()->findServer($token));
    }

    public function testOneTokenCannotBelongToTwoServers(): void
    {
        $hash = 'sha256:' . hash('sha256', $token = bin2hex(random_bytes(32)));
        $first = $this->persistServer();
        $this->tester->execute(['server' => $first->name, '--hash' => $hash]);

        $second = $this->persistServer();
        $status = $this->tester->execute(['server' => $second->name, '--hash' => $hash]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString($first->name, $this->tester->getDisplay());
        self::assertSame($first, $this->tokenService()->findServer($token));
    }

    public function testWithoutAServerThereIsNobodyToGiveATokenTo(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute([]));
    }

    private function tokenIn(string $output): string
    {
        self::assertSame(1, preg_match('/\b[0-9a-f]{64}\b/', $output, $matches), 'The command should print the token once.');

        return $matches[0];
    }

    private function tokenService(): ServerApiTokenService
    {
        return static::getContainer()->get(ServerApiTokenService::class);
    }

    private function persistServer(): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'command-test-' . bin2hex(random_bytes(6));
        $server->owner = 'command-test';
        $server->host = bin2hex(random_bytes(6)) . '.example.org';
        $this->entityManager->persist($server);
        $this->entityManager->flush();

        return $server;
    }
}
