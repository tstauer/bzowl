<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Repository\MessageRecipientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the inbox unread counter behind the folder badge.
 * Each test runs in a transaction that is rolled back on teardown.
 */
class MessageRecipientRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MessageRecipientRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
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
    ): void {
        $message = new MessageEntity();
        $message->subject = 'Unread counter test';
        $message->content = 'Body';

        $copy = new MessageRecipientEntity();
        $copy->user = $owner;
        $copy->folder = $folder;
        $copy->status = $status;
        $copy->isDeleted = $isDeleted;
        $message->addRecipient($copy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();
    }
}
