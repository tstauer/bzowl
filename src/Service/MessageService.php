<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MessageTeamViewData;
use App\Dto\MessageViewData;
use App\Dto\UserViewData;
use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Repository\MessageRecipientRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;

final readonly class MessageService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageRecipientRepository $recipientRepository,
    ) {
    }

    public function createMessage(
        UserEntity $user,
        MessageEntity $messageEntity
    ): void {
        $messageEntity->sentAt = new DateTimeImmutable();
        $messageEntity->sender = $user;

        // build recipients
        $recipients = new ArrayCollection();

        // 1. Start with the Author's copy (Outbox)
        $authorRecipient = $this->createRecipient(
            $messageEntity,
            $user,
            MessageFolderEnum::OUTBOX,
            MessageStatusEnum::READ
        );
        $recipients->add($authorRecipient);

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
        $this->entityManager->flush();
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
        $senderData = new UserViewData(
            $sender->id,
            $sender->username,
            $sender->team?->name,
            $sender->team?->id,
            $sender->createdAt,
            $sender->lastLoginAt,
            $sender->location,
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
                $user->location,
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
        $recipients = $this->recipientRepository->findByUserAndFolderOrderedByMessageId($user, $folder);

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

    public function countUnreadInbox(UserEntity $user): int
    {
        return $this->recipientRepository->countUnreadInbox($user);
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
