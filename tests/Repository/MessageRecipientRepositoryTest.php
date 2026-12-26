<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Repository\MessageRecipientRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the inbox unread counter behind the folder badge,
 * and for the order of a folder's list.
 * Each test runs in a transaction that is rolled back on teardown.
 */
class MessageRecipientRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MessageRecipientRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(MessageRecipientRepository::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testCountsOnlyTheUsersUnreadAndUndeletedInboxCopies(): void
    {
        $user = $this->createUser();
        $otherUser = $this->createUser();

        $this->createCopy($user, MessageFolderEnum::INBOX, MessageStatusEnum::UNREAD);
        $this->createCopy($user, MessageFolderEnum::INBOX, MessageStatusEnum::UNREAD);
        $this->createCopy($user, MessageFolderEnum::INBOX, MessageStatusEnum::READ);
        $this->createCopy($user, MessageFolderEnum::OUTBOX, MessageStatusEnum::UNREAD);
        $this->createCopy($user, MessageFolderEnum::INBOX, MessageStatusEnum::UNREAD, isDeleted: true);
        $this->createCopy($otherUser, MessageFolderEnum::INBOX, MessageStatusEnum::UNREAD);

        $this->assertSame(2, $this->repository->countUnreadInbox($user));
    }

    public function testUserWithoutMessagesHasNothingUnread(): void
    {
        $this->assertSame(0, $this->repository->countUnreadInbox($this->createUser()));
    }

    /**
     * The list shows each message's date, so it goes by that date, newest
     * first, whatever order the messages were stored in; the same date goes
     * by the later stored one first.
     */
    public function testAFolderListsTheNewestMessageFirst(): void
    {
        $user = $this->createUser();
        foreach ([MessageFolderEnum::INBOX, MessageFolderEnum::OUTBOX] as $folder) {
            $older = $this->createCopy($user, $folder, MessageStatusEnum::READ, sentAt: '2026-03-01 10:00:00');
            $newest = $this->createCopy($user, $folder, MessageStatusEnum::READ, sentAt: '2026-11-01 10:00:00');
            $oldest = $this->createCopy($user, $folder, MessageStatusEnum::READ, sentAt: '2026-01-01 10:00:00');
            $sameAsOlder = $this->createCopy($user, $folder, MessageStatusEnum::READ, sentAt: '2026-03-01 10:00:00');

            $listed = array_map(
                static fn (MessageRecipientEntity $copy) => $copy->message->id,
                $this->repository->findByUserAndFolderNewestFirst($user, $folder),
            );

            $this->assertSame([$newest->id, $sameAsOlder->id, $older->id, $oldest->id], $listed, $folder->value);
        }
    }

    private function createUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createCopy(
        UserEntity $owner,
        MessageFolderEnum $folder,
        MessageStatusEnum $status,
        bool $isDeleted = false,
        ?string $sentAt = null,
    ): MessageEntity {
        $message = new MessageEntity();
        $message->subject = 'Unread counter test';
        $message->content = 'Body';
        if (null !== $sentAt) {
            $message->sentAt = new DateTimeImmutable($sentAt);
        }

        $copy = new MessageRecipientEntity();
        $copy->user = $owner;
        $copy->folder = $folder;
        $copy->status = $status;
        $copy->isDeleted = $isDeleted;
        $message->addRecipient($copy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }
}
