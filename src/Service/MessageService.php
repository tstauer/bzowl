<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MessageTeamViewData;
use App\Dto\MessageViewData;
use App\Dto\UnreadInboxViewData;
use App\Dto\UserViewData;
use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Event\MessageCreatedEvent;
use App\Repository\MessageRecipientRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class MessageService
{
    private const int EARLIER_MAX = 20;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageRecipientRepository $recipientRepository,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * Fills in the recipient a "Send message" link asks for
     * (/messages/create?user=12 or ?team=3). Whoever cannot receive the
     * message (see addRecipients()) is left out quietly: the form then simply
     * starts empty.
     */
    public function prefillRecipients(MessageEntity $messageEntity, ?int $userId, ?int $teamId, UserEntity $sender): void
    {
        $this->addRecipients(
            $messageEntity,
            $userId !== null ? [$userId] : [],
            $teamId !== null ? [$teamId] : [],
            $sender,
        );
    }

    /**
     * Addresses a reply to the original sender, or with $toAll to everyone in
     * the conversation: the sender, the players, and the teams of the original
     * message; never to the person replying or anyone who cannot receive it any
     * more. A reply to one's own message always goes to everyone it was sent to.
     *
     * A sender without a copy left the conversation on the old website, so no
     * answer goes there. One who deleted their copy still has it, marked.
     */
    public function addressReply(MessageEntity $reply, MessageEntity $original, UserEntity $sender, bool $toAll = false): void
    {
        $senderIds = $original->recipients->exists(
            static fn(int $key, MessageRecipientEntity $copy): bool => $copy->user->id === $original->sender?->id,
        ) ? [(int) $original->sender->id] : [];

        if (!$toAll && $original->sender !== null && $original->sender->id !== $sender->id) {
            $this->addRecipients($reply, $senderIds, [], $sender);

            return;
        }

        $userIds = $original->addressedUsers->map(static fn(UserEntity $user): ?int => $user->id)->getValues();
        $teamIds = $original->addressedTeams->map(static fn(TeamEntity $team): ?int => $team->id)->getValues();

        $this->addRecipients($reply, array_values(array_filter([...$userIds, ...$senderIds])), array_values(array_filter($teamIds)), $sender);
    }

    /** Whether "Reply to all" reaches anyone "Reply" does not. */
    public function canReplyToAll(MessageEntity $original, UserEntity $user): bool
    {
        if ($original->sender === null || $original->sender->id === $user->id) {
            return false;
        }
        $reply = new MessageEntity();
        $this->addressReply($reply, $original, $user, true);

        return !$reply->addressedTeams->isEmpty()
            || $reply->addressedUsers->exists(static fn(int $key, UserEntity $player): bool => $player->id !== $original->sender->id);
    }

    /**
     * Adds only who can receive the message: active players other than the
     * sender, and teams that are not deactivated and have members (the same
     * rule as the "To" picker, see UserRepository and TeamRepository).
     *
     * @param list<int> $userIds
     * @param list<int> $teamIds
     */
    private function addRecipients(MessageEntity $messageEntity, array $userIds, array $teamIds, UserEntity $sender): void
    {
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(UserEntity::class);
        foreach ($userRepository->findRecipientsByIds($userIds, $sender) as $player) {
            $messageEntity->addressedUsers->add($player);
        }

        /** @var TeamRepository $teamRepository */
        $teamRepository = $this->entityManager->getRepository(TeamEntity::class);
        foreach ($teamRepository->findRecipientsByIds($teamIds) as $team) {
            $messageEntity->addressedTeams->add($team);
        }
    }

    /**
     * @param UserEntity|null $user the sender; null for the league, which keeps no Sent copy
     *
     * @return MessageEntity the message as stored: for the same form sent again
     *                       (the same sender and one-time key), the one sent the first time
     */
    public function createMessage(
        ?UserEntity $user,
        MessageEntity $messageEntity
    ): MessageEntity {
        $sent = $this->findSentBefore($user, $messageEntity);
        if ($sent !== null) {
            return $sent;
        }

        $messageEntity->sentAt = new DateTimeImmutable();
        $messageEntity->sender = $user;

        // build recipients
        $recipients = new ArrayCollection();

        // 1. Start with the Author's copy (Outbox)
        if ($user !== null) {
            $recipients->add($this->createRecipient(
                $messageEntity,
                $user,
                MessageFolderEnum::OUTBOX,
                MessageStatusEnum::READ
            ));
        }

        // 2. Collect all unique target users for the Inbox copies
        $targetUsers = [];

        // Add explicitly addressed users
        foreach ($messageEntity->addressedUsers as $addressedUser) {
            $targetUsers[$addressedUser->id] = $addressedUser;
        }

        // Add users from teams (Flattening)
        foreach ($messageEntity->addressedTeams as $addressedTeam) {
            foreach ($addressedTeam->members as $teamUser) {
                $targetUsers[$teamUser->id] = $teamUser;
            }
        }

        // 3. Create Inbox recipients for unique targets
        foreach ($targetUsers as $targetUser) {
            if ($targetUser === $messageEntity->sender) {
                continue;
            }

            $recipients->add(
                $this->createRecipient(
                    $messageEntity,
                    $targetUser,
                    MessageFolderEnum::INBOX,
                    MessageStatusEnum::UNREAD
                )
            );
        }

        // 4. Attach recipients to the message
        $messageEntity->recipients = $recipients;

        $this->entityManager->persist($messageEntity);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Sent twice at the same moment: the database let the other request store it.
            // The entity manager is closed now, so only read.
            return $this->findSentBefore($user, $messageEntity) ?? throw $exception;
        }
        $this->eventDispatcher->dispatch(new MessageCreatedEvent($messageEntity));

        return $messageEntity;
    }

    /**
     * The message the same form sent before. Notices the website sends itself
     * have no key and are never a repeat.
     */
    private function findSentBefore(?UserEntity $sender, MessageEntity $messageEntity): ?MessageEntity
    {
        if ($messageEntity->submissionKey === null) {
            return null;
        }

        return $this->entityManager->getRepository(MessageEntity::class)->findOneBy([
            'sender' => $sender,
            'submissionKey' => $messageEntity->submissionKey,
        ]);
    }

    private function createRecipient(
        MessageEntity $messageEntity,
        UserEntity $user,
        MessageFolderEnum $messageFolder,
        MessageStatusEnum $messageStatus
    ): MessageRecipientEntity {
        $recipient = new MessageRecipientEntity();
        $recipient->user = $user;
        $recipient->folder = $messageFolder;
        $recipient->status = $messageStatus;
        $recipient->message = $messageEntity;

        return $recipient;
    }

    public function getViewData(
        MessageEntity $messageEntity,
        MessageRecipientEntity $messageRecipientEntity
    ): MessageViewData {
        $sender = $messageEntity->sender;
        $senderData = $sender === null ? null : new UserViewData(
            $sender->id,
            $sender->username,
            $sender->team?->name,
            $sender->team?->id,
            $sender->createdAt,
            $sender->lastLoginAt,
            $sender->country,
            $sender->timezone,
            $sender->description,
            null,
            $sender->avatarFilename,
            null,
            null,
        );

        $addressedUsers = array_map(
            fn(UserEntity $user) => new UserViewData(
                $user->id,
                $user->username,
                $user->team?->name,
                $user->team?->id,
                $user->createdAt,
                $user->lastLoginAt,
                $user->country,
                $user->timezone,
                $user->description,
                null,
                $user->avatarFilename,
                null,
                null,
            ),
            $messageEntity->addressedUsers->toArray()
        );

        $addressedTeams = array_map(
            fn(TeamEntity $team) => new MessageTeamViewData(
                $team->id,
                $team->name,
            ),
            $messageEntity->addressedTeams->toArray()
        );

        return new MessageViewData(
            $messageEntity->id,
            $senderData,
            $messageEntity->subject,
            $messageEntity->content,
            $messageRecipientEntity->status,
            $messageRecipientEntity->folder,
            $messageEntity->sentAt,
            $addressedUsers,
            $addressedTeams,
        );
    }

    public function getListViewData(
        UserEntity $user,
        MessageFolderEnum $folder
    ): array {
        $recipients = $this->recipientRepository->findByUserAndFolderNewestFirst($user, $folder);

        return array_map(
            fn(MessageRecipientEntity $recipient) => $this->getViewData($recipient->message, $recipient),
            $recipients
        );
    }

    public function getViewDataByUser(UserEntity $user, MessageEntity $messageEntity): ?MessageViewData
    {
        $recipient = $this->findActiveCopy($user, $messageEntity);

        if (null === $recipient) {
            return null;
        }

        return $this->getViewData($messageEntity, $recipient);
    }

    /**
     * Per-recipient soft delete: only the user's own folder copy is flagged,
     * the message and every other recipient's copy stay untouched.
     */
    public function deleteForUser(UserEntity $user, MessageEntity $messageEntity): void
    {
        $recipient = $this->findActiveCopy($user, $messageEntity);

        if (null === $recipient) {
            throw new LogicException('Only a message the user still holds a copy of can be deleted.');
        }

        $recipient->isDeleted = true;
        $this->entityManager->flush();
    }

    /**
     * Read state is tracked per recipient, so only the viewing user's copy
     * changes; already-read copies are left alone to avoid a pointless write.
     */
    public function markAsRead(UserEntity $user, MessageEntity $messageEntity): void
    {
        $recipient = $this->findActiveCopy($user, $messageEntity);

        if (null === $recipient || $recipient->status === MessageStatusEnum::READ) {
            return;
        }

        $recipient->status = MessageStatusEnum::READ;
        $this->entityManager->flush();
    }

    public function unreadInbox(UserEntity $user): UnreadInboxViewData
    {
        // The time first: a message read while this counts belongs to a later
        // count, so the later one must win in the browser.
        $countedAt = (int) new DateTimeImmutable()->format('Uv');

        return new UnreadInboxViewData($user->id, $this->recipientRepository->countUnreadInbox($user), $countedAt);
    }

    /**
     * The messages this one answers, newest first, as far back as
     * EARLIER_MAX answers. Only those the user has a copy of: someone may have
     * been added to a conversation later, or have deleted a message.
     *
     * @return list<MessageViewData>
     */
    public function earlierMessages(UserEntity $user, MessageEntity $messageEntity): array
    {
        $earlier = [];
        $parent = $messageEntity->parent;
        for ($i = 0; $parent !== null && $i < self::EARLIER_MAX; ++$i) {
            $earlier[] = $this->getViewDataByUser($user, $parent);
            $parent = $parent->parent;
        }

        return array_values(array_filter($earlier));
    }

    private function findActiveCopy(UserEntity $user, MessageEntity $messageEntity): ?MessageRecipientEntity
    {
        return $this->recipientRepository->findOneBy([
            'user' => $user,
            'message' => $messageEntity,
            'isDeleted' => false,
        ]);
    }
}
