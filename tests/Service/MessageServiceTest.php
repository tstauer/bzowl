<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Event\MessageCreatedEvent;
use App\Repository\MessageRecipientRepository;
use App\Repository\MessageRepository;
use App\Service\MessageService;
use DateTimeImmutable;
use Exception;
use LogicException;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class MessageServiceTest extends TestCase
{
    public function testGetViewDataMapsMessageToViewData(): void
    {
        $service = new MessageService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(MessageRecipientRepository::class),
            $this->createStub(EventDispatcherInterface::class),
        );

        $sender = new UserEntity();
        $sender->id = 1;
        $sender->username = 'ts';

        $message = new MessageEntity();
        $message->id = 42;
        $message->sender = $sender;
        $message->subject = 'Hello';
        $message->content = 'World';
        $message->sentAt = new DateTimeImmutable('2024-01-01 12:00:00');
        $message->addressedUsers = new ArrayCollection();
        $message->addressedTeams = new ArrayCollection();

        $recipient = new MessageRecipientEntity();
        $recipient->status = MessageStatusEnum::UNREAD;

        $viewData = $service->getViewData($message, $recipient);

        $this->assertSame(42, $viewData->id);
        $this->assertSame('Hello', $viewData->subject);
        $this->assertSame('World', $viewData->content);
        $this->assertSame(MessageStatusEnum::UNREAD, $viewData->status);
        $this->assertSame('ts', $viewData->sender->username);
        $this->assertNull($viewData->sender->bzbbId);
        $this->assertNull($viewData->sender->bzbbProfileUrl);
        $this->assertSame([], $viewData->addressedUsers);
        $this->assertSame([], $viewData->addressedTeams);
    }

    public function testDeleteForUserSoftDeletesOnlyTheViewersCopy(): void
    {
        $user = new UserEntity();
        $message = new MessageEntity();
        $copy = new MessageRecipientEntity();
        $copy->user = $user;
        $copy->message = $message;
        $copy->folder = MessageFolderEnum::OUTBOX;

        $repository = $this->createMock(MessageRecipientRepository::class);
        $repository->expects($this->once())
            ->method('findOneBy')
            ->with(['user' => $user, 'message' => $message, 'isDeleted' => false])
            ->willReturn($copy);

        // Per-recipient soft delete: the message row (and every other
        // recipient's copy) stays; only this copy is flagged.
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('remove');
        $entityManager->expects($this->once())->method('flush');

        $service = new MessageService($entityManager, $repository, $this->createStub(EventDispatcherInterface::class));
        $service->deleteForUser($user, $message);

        $this->assertTrue($copy->isDeleted);
        $this->assertSame(MessageFolderEnum::OUTBOX, $copy->folder);
    }

    public function testDeleteForUserRejectsAMessageWithoutAnActiveCopy(): void
    {
        $repository = $this->createStub(MessageRecipientRepository::class);
        $repository->method('findOneBy')->willReturn(null);

        $service = new MessageService($this->createStub(EntityManagerInterface::class), $repository, $this->createStub(EventDispatcherInterface::class));

        $this->expectException(LogicException::class);
        $service->deleteForUser(new UserEntity(), new MessageEntity());
    }

    public function testGetViewDataByUserIgnoresSoftDeletedCopies(): void
    {
        $user = new UserEntity();
        $message = new MessageEntity();

        $repository = $this->createMock(MessageRecipientRepository::class);
        $repository->expects($this->once())
            ->method('findOneBy')
            ->with(['user' => $user, 'message' => $message, 'isDeleted' => false])
            ->willReturn(null);

        $service = new MessageService($this->createStub(EntityManagerInterface::class), $repository, $this->createStub(EventDispatcherInterface::class));

        $this->assertNull($service->getViewDataByUser($user, $message));
    }

    public function testMarkAsReadFlipsTheViewersUnreadCopyToRead(): void
    {
        $recipient = new MessageRecipientEntity();
        $recipient->status = MessageStatusEnum::UNREAD;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $this->serviceFindingRecipient($entityManager, $recipient)->markAsRead(new UserEntity(), new MessageEntity());

        $this->assertSame(MessageStatusEnum::READ, $recipient->status);
    }

    public function testMarkAsReadSkipsTheWriteForAnAlreadyReadCopy(): void
    {
        $recipient = new MessageRecipientEntity();
        $recipient->status = MessageStatusEnum::READ;

        // Re-opening a read message must not cost a database write.
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $this->serviceFindingRecipient($entityManager, $recipient)->markAsRead(new UserEntity(), new MessageEntity());

        $this->assertSame(MessageStatusEnum::READ, $recipient->status);
    }

    public function testMarkAsReadIgnoresUsersWithoutACopy(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $this->serviceFindingRecipient($entityManager, null)->markAsRead(new UserEntity(), new MessageEntity());
    }

    /**
     * A player who is addressed directly and also through a team gets the
     * message once. The sender keeps one copy in the Sent folder and no copy
     * in the inbox, even as a member of an addressed team.
     */
    public function testCreateMessageGivesEveryRecipientExactlyOneCopy(): void
    {
        $sender = $this->player(1, 'sender');
        $direct = $this->player(2, 'direct');
        $teammate = $this->player(3, 'teammate');

        $team = new TeamEntity();
        $team->id = 7;
        foreach ([$sender, $direct, $teammate] as $member) {
            $team->members->add($member);
        }

        $message = new MessageEntity();
        $message->addressedUsers->add($direct);
        $message->addressedTeams->add($team);

        $service = new MessageService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(MessageRecipientRepository::class),
            $this->createStub(EventDispatcherInterface::class),
        );
        $service->createMessage($sender, $message);

        $copies = array_map(
            static fn(MessageRecipientEntity $copy): string => $copy->folder->value . ':' . $copy->user->username,
            $message->recipients->toArray(),
        );
        sort($copies);
        $this->assertSame(['inbox:direct', 'inbox:teammate', 'outbox:sender'], $copies);
    }

    /** A message from the league has no person as sender, so nobody keeps a Sent copy. */
    public function testAMessageFromTheLeagueHasNoSenderAndNoSentCopy(): void
    {
        $recipient = $this->player(2, 'direct');
        $message = new MessageEntity();
        $message->id = 5;
        $message->addressedUsers->add($recipient);

        $service = new MessageService($this->createStub(EntityManagerInterface::class), $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class));
        $service->createMessage(null, $message);

        $this->assertNull($message->sender);
        $this->assertCount(1, $message->recipients);
        $copy = $message->recipients->first();
        $this->assertSame([MessageFolderEnum::INBOX, $recipient], [$copy->folder, $copy->user]);
        $this->assertNull($service->getViewData($message, $copy)->sender);
    }

    /**
     * Notices the website sends itself (a member removed, a match reported)
     * carry no key. Looking for "the same sender without a key" would find any
     * earlier notice and swallow this one.
     */
    public function testANoticeWithoutAKeyIsNeverTakenForARepeat(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('getRepository');
        $entityManager->expects($this->once())->method('flush');
        $message = new MessageEntity();
        $message->addressedUsers->add($this->player(2, 'direct'));

        $sent = new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class))
            ->createMessage($this->player(1, 'sender'), $message);

        $this->assertSame($message, $sent);
    }

    /**
     * The database refused a duplicate, but not of this form: no earlier
     * message has its key. That is a failure of the website and must show.
     */
    /** Once stored, the message is announced; the same form sent again announces nothing. */
    public function testOnlyANewMessageIsAnnounced(): void
    {
        $message = new MessageEntity();
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($this->once())->method('dispatch')
            ->with($this->callback(static fn(MessageCreatedEvent $event): bool => $event->message === $message))
            ->willReturnArgument(0);
        new MessageService($this->createStub(EntityManagerInterface::class), $this->createStub(MessageRecipientRepository::class), $dispatcher)
            ->createMessage($this->player(1, 'sender'), $message);

        $repeat = new MessageEntity();
        $repeat->submissionKey = str_repeat('ab', 16);
        $messages = $this->createStub(EntityRepository::class);
        $messages->method('findOneBy')->willReturn($message);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($messages);
        $silent = $this->createMock(EventDispatcherInterface::class);
        $silent->expects($this->never())->method('dispatch');
        new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $silent)
            ->createMessage($this->player(1, 'sender'), $repeat);
    }

    public function testAnotherDuplicateInTheDatabaseIsNotTakenForARepeat(): void
    {
        $repository = $this->createStub(MessageRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('flush')->willThrowException(new UniqueConstraintViolationException(
            new class ('Duplicate entry') extends Exception implements DriverException {
                public function getSQLState(): ?string
                {
                    return '23000';
                }
            },
            null,
        ));
        $message = new MessageEntity();
        $message->submissionKey = str_repeat('ab', 16);

        $this->expectException(UniqueConstraintViolationException::class);

        new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class))
            ->createMessage($this->player(1, 'sender'), $message);
    }

    private function player(int $id, string $username): UserEntity
    {
        $player = new UserEntity();
        $player->id = $id;
        $player->username = $username;

        return $player;
    }

    private function serviceFindingRecipient(
        EntityManagerInterface $entityManager,
        ?MessageRecipientEntity $recipient,
    ): MessageService {
        $repository = $this->createStub(MessageRecipientRepository::class);
        $repository->method('findOneBy')->willReturn($recipient);

        return new MessageService($entityManager, $repository, $this->createStub(EventDispatcherInterface::class));
    }
}
