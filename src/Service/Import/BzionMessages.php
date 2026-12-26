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
 * Private messages, for those alone who can read them on the old website
 * today: the players in the conversation. Who left has no copy, not even of
 * what they wrote, and no answer reaches them (MessageService::addressReply()).
 *
 * Stored directly, not with MessageService::createMessage(): that would send
 * them again, with e-mails and the time of today.
 */
final readonly class BzionMessages
{
    /** So many at once, then the memory is emptied. */
    private const int BATCH = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Messages');
        /** @var array<int, array<int, bool>> $members conversation => player => whether they read it to its end */
        $members = [];
        foreach ($old->rows('SELECT player, conversation, `read` FROM player_conversations ORDER BY player') as $row) {
            $members[(int) $row['conversation']][(int) $row['player']] = (int) $row['read'] === 1;
        }
        // The website's own notes ("Anna left the conversation") have an event type.
        $readable = "m.status IN ('visible', 'reported') AND m.event_type IS NULL AND m.player_from IS NOT NULL AND c.status IN ('active', 'reported')";
        $newest = $old->pairs(sprintf('SELECT m.conversation_to, MAX(m.id) FROM messages m JOIN conversations c ON c.id = m.conversation_to WHERE %s GROUP BY m.conversation_to', $readable));

        /** @var array<int, int> $latest conversation => the message before the next one */
        $latest = [];
        $taken = $lastId = 0;
        do {
            $read = 0;
            $rows = $old->rows(sprintf('SELECT m.*, c.subject FROM messages m JOIN conversations c ON c.id = m.conversation_to WHERE %s AND m.id > %d ORDER BY m.id LIMIT %d', $readable, $lastId, self::BATCH));
            foreach ($rows as $row) {
                ++$read;
                $lastId = (int) $row['id'];
                $report->at('Messages', $lastId);
                $conversation = (int) $row['conversation_to'];
                if (!isset($members[$conversation])) {
                    continue;
                }

                $this->store($row, $members[$conversation], $latest[$conversation] ?? null, $lastId === (int) $newest[$conversation]);
                $latest[$conversation] = $lastId;
                ++$taken;
            }
            $this->entityManager->flush();
            $this->entityManager->clear();
        } while ($read === self::BATCH);

        $report->count('Messages', $old->count('messages'), $taken);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, bool>     $members player => whether they read the conversation to its end
     */
    private function store(array $row, array $members, ?int $parentId, bool $isNewest): void
    {
        $id = (int) $row['id'];
        $sender = (int) $row['player_from'];

        $message = new MessageEntity();
        $message->id = $id;
        $message->sender = $this->player($sender);
        $message->subject = ($parentId === null ? '' : 'Re: ') . $row['subject'];
        $message->content = $row['message'];
        $message->sentAt = OldDatabase::time($row['timestamp']) ?? $this->clock->now();
        $message->parent = $parentId === null ? null : $this->entityManager->getReference(MessageEntity::class, $parentId);
        // Without a key it would count as written by the website.
        $message->submissionKey = md5('import ' . $id);

        foreach ($members as $member => $hasRead) {
            $isSender = $member === $sender;
            if (!$isSender) {
                // The players of today, not their teams: those have other members by now.
                $message->addressedUsers->add($this->player($member));
            }
            $copy = new MessageRecipientEntity();
            $copy->user = $this->player($member);
            $copy->folder = $isSender ? MessageFolderEnum::OUTBOX : MessageFolderEnum::INBOX;
            $copy->status = $isSender || $hasRead || !$isNewest ? MessageStatusEnum::READ : MessageStatusEnum::UNREAD;
            $message->addRecipient($copy);
        }
        $this->entityManager->persist($message);
    }

    private function player(int $id): UserEntity
    {
        return $this->entityManager->getReference(UserEntity::class, $id);
    }
}
