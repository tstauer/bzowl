<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Enum\MatchTypeEnum;
use DateTimeImmutable;

final readonly class BzionMatches
{
    public function __construct(
        private MatchImport $matchImport,
    ) {
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Matches');
        $report->count('Matches', $old->count('matches'), $this->matchImport->import($this->matches($old, $report), $report));
    }

    /** @return iterable<OldMatch> */
    private function matches(OldDatabase $old, ImportReport $report): iterable
    {
        /** @var array<int, array<int, list<int>>> $players match => side (0 or 1) => players */
        $players = [];
        foreach ($old->rows('SELECT match_id, user_id, team_loyalty FROM match_participation ORDER BY match_id, user_id') as $row) {
            $players[(int) $row['match_id']][(int) $row['team_loyalty'] === 1 ? 1 : 0][] = (int) $row['user_id'];
        }

        foreach ($old->rows("SELECT m.*, maps.name AS map_name FROM matches m LEFT JOIN maps ON maps.id = m.map WHERE m.status IN ('entered', 'reported') ORDER BY m.id") as $row) {
            $id = (int) $row['id'];
            $report->at('Matches', $id);
            $first = self::side($row, 'a', $players[$id][0] ?? []);
            $second = self::side($row, 'b', $players[$id][1] ?? []);
            if ($first === null || $second === null) {
                // The database would take it, but nothing could name such a side.
                $report->note('Matches with a side without a team and without a color, left out', sprintf('Match %d of %s', $id, $row['timestamp']));
                continue;
            }

            yield new OldMatch(
                $id,
                $row['match_type'] === 'official' ? MatchTypeEnum::OFFICIAL : MatchTypeEnum::FUN,
                self::start($row),
                (int) $row['duration'],
                $row['entered_by'] === null ? null : (int) $row['entered_by'],
                OldDatabase::time($row['updated']),
                [$first, $second],
                $row['map_name'],
            );
        }
    }

    /**
     * Nobody is named for a match that a game server reported. It did so when
     * the match was over, and that time was stored: 20:30 for a match of 30
     * minutes that started at 20:00. What a referee typed in stays as it is,
     * since the form did not say whether it asked for the start or the end.
     *
     * @param array<string, mixed> $row
     */
    private static function start(array $row): ?DateTimeImmutable
    {
        $stored = OldDatabase::time($row['timestamp']);

        return $row['entered_by'] === null ? $stored?->modify(sprintf('-%d minutes', $row['duration'])) : $stored;
    }

    /**
     * An official match shows the team of a side, and its color only without
     * one; every other match shows the colors. So did the old website.
     *
     * @param array<string, mixed> $row
     * @param list<int>            $players
     */
    private static function side(array $row, string $letter, array $players): ?OldMatchSide
    {
        $team = $row['team_' . $letter] === null ? null : (int) $row['team_' . $letter];
        $color = (string) $row[sprintf('team_%s_color', $letter)];
        if ($row['match_type'] !== 'official' && $color !== '') {
            $team = null;
        }
        if ($team === null && $color === '') {
            return null;
        }

        return new OldMatchSide($team, $color === '' ? null : $color, (int) $row[sprintf('team_%s_points', $letter)], $players);
    }
}
