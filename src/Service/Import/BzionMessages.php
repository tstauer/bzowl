<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Private messages, for those alone who can read them on the old website
 * today: the players in the conversation. Who left has no copy, not even of
 * what they wrote, and no answer reaches them (MessageService::addressReply()).
 */
final readonly class BzionMessages
{
    /** So many rows are read at once. */
    private const int BATCH = 1000;

    /** The website's own notes ("Anna left the conversation") have an event type. */
    private const string READABLE = "m.status IN ('visible', 'reported') AND m.event_type IS NULL AND m.player_from IS NOT NULL AND c.status IN ('active', 'reported')";

    public function __construct(
        private MessageImport $messageImport,
    ) {
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Messages');
        $report->count('Messages', $old->count('messages'), $this->messageImport->import($this->messages($old, $report)));
    }

    /** @return iterable<OldMessage> */
    private function messages(OldDatabase $old, ImportReport $report): iterable
    {
        /** @var array<int, array<int, bool>> $members conversation => player => whether they read it to its end */
        $members = [];
        foreach ($old->rows('SELECT player, conversation, `read` FROM player_conversations ORDER BY player') as $row) {
            $members[(int) $row['conversation']][(int) $row['player']] = (int) $row['read'] === 1;
        }
        $newest = $old->pairs(sprintf('SELECT m.conversation_to, MAX(m.id) FROM messages m JOIN conversations c ON c.id = m.conversation_to WHERE %s GROUP BY m.conversation_to', self::READABLE));

        /** @var array<int, int> $latest conversation => the message before the next one */
        $latest = [];
        $id = 0;
        do {
            $read = 0;
            $rows = $old->rows(sprintf('SELECT m.*, c.subject FROM messages m JOIN conversations c ON c.id = m.conversation_to WHERE %s AND m.id > %d ORDER BY m.id LIMIT %d', self::READABLE, $id, self::BATCH));
            foreach ($rows as $row) {
                ++$read;
                $id = (int) $row['id'];
                $report->at('Messages', $id);
                $conversation = (int) $row['conversation_to'];
                if (!isset($members[$conversation])) {
                    continue;
                }

                $copies = [];
                foreach ($members[$conversation] as $player => $hasRead) {
                    // Only the last message can be unread.
                    $copies[] = new OldMessageCopy($player, $hasRead || $id !== (int) $newest[$conversation]);
                }
                $parent = $latest[$conversation] ?? null;
                $latest[$conversation] = $id;

                yield new OldMessage(
                    $id,
                    (int) $row['player_from'],
                    ($parent === null ? '' : 'Re: ') . $row['subject'],
                    $row['message'],
                    OldDatabase::time($row['timestamp']),
                    $parent,
                    $copies,
                );
            }
        } while ($read === self::BATCH);
    }
}
