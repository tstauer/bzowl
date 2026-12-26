<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Enum\MatchTypeEnum;

/** Every match was an official one of two teams; the old website did not know who played. */
final readonly class BzOwlMatches
{
    public function __construct(
        private MatchImport $matchImport,
    ) {
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Matches');
        $taken = $this->matchImport->import($this->matches($old, $report), $report);
        $report->count('Matches', $old->count('matches'), $taken);
    }

    /** @return iterable<OldMatch> */
    private function matches(OldDatabase $old, ImportReport $report): iterable
    {
        // The match itself names who changed it last, the oldest entry of its history who entered it.
        $rows = $old->rows(
            'SELECT m.*, u.id AS entered_by FROM matches m
            LEFT JOIN matches_edit_stats e ON e.id = (SELECT MIN(first.id) FROM matches_edit_stats first WHERE first.match_id = m.id)
            LEFT JOIN users u ON u.id = COALESCE(e.userid, m.userid)
            ORDER BY m.id',
        );
        $last = null;
        foreach ($rows as $row) {
            $report->at('Matches', (int) $row['id']);
            $playedAt = $old->localTime($row['timestamp']);
            $last = max($last, $playedAt);

            yield new OldMatch(
                (int) $row['id'],
                MatchTypeEnum::OFFICIAL,
                $playedAt,
                (int) $row['duration'],
                $row['entered_by'] === null ? null : (int) $row['entered_by'],
                // Its end: when it was entered is unknown.
                $playedAt?->modify(sprintf('+%d minutes', $row['duration'])),
                [
                    new OldMatchSide((int) $row['team1_id'], null, (int) $row['team1_points']),
                    new OldMatchSide((int) $row['team2_id'], null, (int) $row['team2_points']),
                ],
            );
        }
        if ($last !== null) {
            $report->hint(sprintf('The last match was at %s UTC, which was %s there. If that is wrong, start again with another --timezone.', $last->format('Y-m-d H:i'), $old->toLocal($last)->format('H:i')));
        }
    }
}
