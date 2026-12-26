<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:maintenance is the one command an operator schedules for the regular
 * upkeep. Which messages go is covered by MessageRepositoryTest.
 */
final class MaintenanceCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->tester = new CommandTester((new Application($kernel))->find('app:maintenance'));
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testItDeletesTheMessagesNobodyHoldsAndSaysHowMany(): void
    {
        $orphan = $this->persistMessage(isDeleted: true);
        $held = $this->persistMessage(isDeleted: false);

        $status = $this->tester->execute([]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(0, $this->countMessages($orphan->id));
        self::assertSame(1, $this->countMessages($held->id));
        self::assertMatchesRegularExpression('/Messages nobody holds any more: [1-9]\d* deleted\./', $this->tester->getDisplay());
    }

    public function testWithNothingLeftItSaysZero(): void
    {
        $this->tester->execute([]);

        $status = $this->tester->execute([]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Messages nobody holds any more: 0 deleted.', $this->tester->getDisplay());
    }

    private function persistMessage(bool $isDeleted): MessageEntity
    {
        $user = new UserEntity();
        $user->username = 'maintenance-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);

        $copy = new MessageRecipientEntity();
        $copy->user = $user;
        $copy->isDeleted = $isDeleted;

        $message = new MessageEntity();
        $message->subject = 'Upkeep test';
        $message->content = 'Body';
        $message->addRecipient($copy);
        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }

    private function countMessages(?int $id): int
    {
        return $this->entityManager->getRepository(MessageEntity::class)->count(['id' => $id]);
    }
}
