<?php

declare(strict_types=1);

namespace App\Service\Import;

/** The old website kept a copy per player, too. A player who deleted theirs does not get it back. */
final readonly class BzOwlMessages
{
    /** So many rows are read at once. */
    private const int BATCH = 1000;

    public function __construct(
        private MessageImport $messageImport,
    ) {
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Messages');
        $taken = $this->messageImport->import($this->messages($old, $report));
        $report->count('Messages', $old->count('pmsystem_msg_storage'), $taken);
    }

    /** @return iterable<OldMessage> */
    private function messages(OldDatabase $old, ImportReport $report): iterable
    {
        /** @var array<int, true> $taken */
        $taken = [];
        $id = 0;
        do {
            $first = $id;
            $read = 0;
            $rows = iterator_to_array($old->rows(sprintf(
                'SELECT s.*, u.id AS known_author FROM pmsystem_msg_storage s LEFT JOIN users u ON u.id = s.author_id WHERE s.id > %d ORDER BY s.id LIMIT %d',
                $id,
                self::BATCH,
            )), false);
            $last = $rows === [] ? $id : (int) $rows[array_key_last($rows)]['id'];
            $copies = $this->copies($old, $first, $last);
            foreach ($rows as $row) {
                ++$read;
                $id = (int) $row['id'];
                $report->at('Messages', $id);
                if (!isset($copies[$id])) {
                    continue;
                }
                $taken[$id] = true;
                $sender = (int) $row['author_id'];

                $own = [];
                foreach ($copies[$id]['read'] as $player => $isRead) {
                    $own[] = new OldMessageCopy($player, $isRead);
                }
                if ($row['known_author'] !== null && !isset($copies[$id]['read'][$sender])) {
                    // So an answer still reaches them, but the message does not come back.
                    $own[] = new OldMessageCopy($sender, true, isDeleted: true);
                }
                $parent = $copies[$id]['answers'];

                yield new OldMessage(
                    $id,
                    $sender === 0 ? null : $sender,
                    html_entity_decode($row['subject'], ENT_QUOTES | ENT_HTML5),
                    (string) $row['message'],
                    $old->localTime($row['timestamp']),
                    // Only an older one, so no two messages can answer each other.
                    $parent < $id && isset($taken[$parent]) ? $parent : null,
                    $own,
                );
            }
        } while ($read === self::BATCH);
    }

    /** @return array<int, array{read: array<int, bool>, answers: int}> message => who has it, and what it answers */
    private function copies(OldDatabase $old, int $after, int $last): array
    {
        $copies = [];
        $rows = $old->rows(sprintf(
            'SELECT c.* FROM pmsystem_msg_users c JOIN users u ON u.id = c.userid WHERE c.msgid > %d AND c.msgid <= %d ORDER BY c.msgid, c.userid',
            $after,
            $last,
        ));
        foreach ($rows as $row) {
            $id = (int) $row['msgid'];
            $player = (int) $row['userid'];
            $copies[$id] ??= ['read' => [], 'answers' => 0];
            $copies[$id]['read'][$player] = ($copies[$id]['read'][$player] ?? false) || $row['msg_status'] === 'read';
            $copies[$id]['answers'] = max($copies[$id]['answers'], (int) $row['msg_replied_to_msgid']);
        }

        return $copies;
    }
}
