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
