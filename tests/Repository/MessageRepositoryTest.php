<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Repository\MessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Which messages the upkeep run deletes for good: those nobody holds a copy
 * of any more, as long as no remaining message answers them.
 * Each test runs in a transaction that is rolled back on teardown.
 */
final class MessageRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MessageRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(MessageRepository::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAMessageEveryHolderDeletedGoesWithItsCopies(): void
    {
        $message = $this->createMessage(copiesDeleted: [true, true]);
        $copyIds = $this->copyIds($message);

        $this->repository->deleteOrphanedMessages();

        self::assertFalse($this->messageExists($message->id));
        self::assertSame([], $this->entityManager->getRepository(MessageRecipientEntity::class)->findBy(['id' => $copyIds]));
    }

    public function testAMessageOneHolderStillHasStaysWithEveryCopy(): void
    {
        $message = $this->createMessage(copiesDeleted: [true, false]);
        $copyIds = $this->copyIds($message);

        $this->repository->deleteOrphanedMessages();

        self::assertTrue($this->messageExists($message->id));
        self::assertCount(2, $this->entityManager->getRepository(MessageRecipientEntity::class)->findBy(['id' => $copyIds]));
    }

    public function testAMessageWithoutAnyCopyGoes(): void
    {
        $message = $this->createMessage(copiesDeleted: []);

        $this->repository->deleteOrphanedMessages();

        self::assertFalse($this->messageExists($message->id));
    }

    /**
     * The chain of answers tells which conversation a message belongs to, so
     * a message stays as long as a message that remains answers it.
     */
    public function testAMessageARemainingMessageAnswersStays(): void
    {
        $first = $this->createMessage(copiesDeleted: [true]);
        $answer = $this->createMessage(copiesDeleted: [false], parent: $first);

        $this->repository->deleteOrphanedMessages();

        self::assertTrue($this->messageExists($first->id));
        self::assertTrue($this->messageExists($answer->id));
    }

    public function testAConversationNobodyHoldsGoesCompletely(): void
    {
        $first = $this->createMessage(copiesDeleted: [true]);
        $answer = $this->createMessage(copiesDeleted: [true], parent: $first);
        $lastAnswer = $this->createMessage(copiesDeleted: [true], parent: $answer);

        $this->repository->deleteOrphanedMessages();

        self::assertFalse($this->messageExists($first->id));
        self::assertFalse($this->messageExists($answer->id));
        self::assertFalse($this->messageExists($lastAnswer->id));
    }

    public function testItTellsHowManyMessagesItDeleted(): void
    {
        $this->createMessage(copiesDeleted: [true]);
        $this->createMessage(copiesDeleted: [true, true]);
        $this->createMessage(copiesDeleted: [false]);
        $before = $this->repository->count([]);

        $deleted = $this->repository->deleteOrphanedMessages();

        self::assertGreaterThanOrEqual(2, $deleted);
        self::assertSame($before - $deleted, $this->repository->count([]));
    }

    public function testASecondRunFindsNothingLeft(): void
    {
        $this->createMessage(copiesDeleted: [true]);
        $this->repository->deleteOrphanedMessages();

        self::assertSame(0, $this->repository->deleteOrphanedMessages());
    }

    /** @param list<bool> $copiesDeleted one copy per entry: whether its holder deleted it */
    private function createMessage(array $copiesDeleted, ?MessageEntity $parent = null): MessageEntity
    {
        $message = new MessageEntity();
        $message->subject = 'Upkeep test';
        $message->content = 'Body';
        $message->parent = $parent;

        foreach ($copiesDeleted as $isDeleted) {
            $copy = new MessageRecipientEntity();
            $copy->user = $this->createUser();
            $copy->isDeleted = $isDeleted;
            $message->addRecipient($copy);
        }

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }

    private function createUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);

        return $user;
    }

    /** @return list<int> */
    private function copyIds(MessageEntity $message): array
    {
        return array_values($message->recipients->map(static fn(MessageRecipientEntity $copy): int => (int) $copy->id)->toArray());
    }

    /** Asked of the database, not of what the entity manager still remembers. */
    private function messageExists(?int $id): bool
    {
        return $this->repository->count(['id' => $id]) === 1;
    }
}
