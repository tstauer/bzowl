<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Private messages, for those alone who have a copy of them.
 *
 * Stored directly, not with MessageService::createMessage(): that would send
 * them again, with e-mails and the time of today.
 */
final readonly class MessageImport
{
    /** So many at once, then the memory is emptied. */
    private const int BATCH = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param iterable<OldMessage> $messages an answer after the message it answers
     *
     * @return int how many
     */
    public function import(iterable $messages): int
    {
        $taken = 0;
        foreach ($messages as $old) {
            $this->store($old);
            if (++$taken % self::BATCH === 0) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $taken;
    }

    private function store(OldMessage $old): void
    {
        $message = new MessageEntity();
        $message->id = $old->id;
        $message->sender = $old->sender === null ? null : $this->player($old->sender);
        $message->subject = $old->subject;
        $message->content = $old->text;
        $message->sentAt = $old->sentAt ?? $this->clock->now();
        $message->parent = $old->parent === null ? null : $this->entityManager->getReference(MessageEntity::class, $old->parent);
        // Without a key it counts as written by the website.
        $message->submissionKey = $old->sender === null ? null : md5('import ' . $old->id);

        foreach ($old->copies as $oldCopy) {
            $isSender = $oldCopy->player === $old->sender;
            if (!$isSender) {
                // The players of today, not their teams: those have other members by now.
                $message->addressedUsers->add($this->player($oldCopy->player));
            }
            $copy = new MessageRecipientEntity();
            $copy->user = $this->player($oldCopy->player);
            $copy->folder = $isSender ? MessageFolderEnum::OUTBOX : MessageFolderEnum::INBOX;
            $copy->status = $isSender || $oldCopy->isRead ? MessageStatusEnum::READ : MessageStatusEnum::UNREAD;
            $copy->isDeleted = $oldCopy->isDeleted;
            $message->addRecipient($copy);
        }
        $this->entityManager->persist($message);
    }

    private function player(int $id): UserEntity
    {
        return $this->entityManager->getReference(UserEntity::class, $id);
    }
}
