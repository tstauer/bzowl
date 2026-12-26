<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The matches with their two sides and players, after the players and teams.
 * No rating comes over: the importer works them out by our own rules.
 */
final readonly class BzionMatches
{
    /** So many at once, then the memory is emptied. */
    private const int BATCH = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private TechnicalAccount $technicalAccount,
    ) {
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Matches');
        /** @var array<int, array<int, list<int>>> $players match => side (0 or 1) => players */
        $players = [];
        foreach ($old->rows('SELECT match_id, user_id, team_loyalty FROM match_participation ORDER BY match_id, user_id') as $row) {
            $players[(int) $row['match_id']][(int) $row['team_loyalty'] === 1 ? 1 : 0][] = (int) $row['user_id'];
        }

        $technicalAccount = null;
        $taken = 0;
        foreach ($old->rows("SELECT * FROM matches WHERE status IN ('entered', 'reported') ORDER BY id") as $row) {
            $id = (int) $row['id'];
            $report->at('Matches', $id);
            $label = sprintf('Match %d of %s', $id, $row['timestamp']);
            $sides = [$this->side($row, 'a'), $this->side($row, 'b')];
            if (in_array(null, $sides, true)) {
                // The database would take it, but nothing could name such a side.
                $report->note('Matches with a side without a team and without a color, left out', $label);
                continue;
            }

            $type = $row['match_type'] === 'official' ? MatchTypeEnum::OFFICIAL : MatchTypeEnum::FUN;
            [$a, $b] = $sides;
            if ($type === MatchTypeEnum::OFFICIAL && $a['team'] === null && $b['team'] === null) {
                // It would have nothing to count for (docs/intent/match-api.md).
                $report->note('Official matches without a league team, taken over as fun matches', $label);
                $type = MatchTypeEnum::FUN;
            }
            if ($a['team'] !== null ? $a['team'] === $b['team'] : $b['team'] === null && $a['color'] === $b['color']) {
                $report->note('Matches with the same color or team on both sides', $label);
                // A team cannot win points from itself.
                $type = MatchTypeEnum::FUN;
            }

            $playedAt = OldDatabase::time($row['timestamp']) ?? $this->clock->now();
            $enteredBy = $row['entered_by'] === null ? $technicalAccount ??= $this->technicalAccount->id() : (int) $row['entered_by'];
            $match = new MatchEntity(
                $this->entityManager->getReference(UserEntity::class, $enteredBy),
                OldDatabase::time($row['updated']) ?? $playedAt,
            );
            $match->id = $id;
            $match->timestamp = $playedAt;
            $match->duration = self::minutes((int) $row['duration']);
            $match->type = $type;
            foreach ($sides as $index => $side) {
                $result = new MatchResultEntity();
                $result->team = $side['team'] === null ? null : $this->entityManager->getReference(TeamEntity::class, $side['team']);
                $result->teamColor = $side['color'];
                $result->score = $side['score'];
                foreach ($players[$id][$index] ?? [] as $player) {
                    $result->addParticipant($this->entityManager->getReference(UserEntity::class, $player));
                }
                $match->addResult($result);
            }
            $this->entityManager->persist($match);

            if (++$taken % self::BATCH === 0) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $report->count('Matches', $old->count('matches'), $taken);
    }

    /**
     * An official match shows the team of a side, and its color only without
     * one; every other match shows the colors. So did the old website.
     *
     * @param array<string, mixed> $row
     *
     * @return array{team: int|null, color: string|null, score: int}|null null for a side nothing can name
     */
    private function side(array $row, string $letter): ?array
    {
        $team = $row['team_' . $letter] === null ? null : (int) $row['team_' . $letter];
        $color = (string) $row[sprintf('team_%s_color', $letter)];
        if ($row['match_type'] !== 'official' && $color !== '') {
            $team = null;
        }
        if ($team === null && $color === '') {
            return null;
        }

        return ['team' => $team, 'color' => $color === '' ? null : $color, 'score' => (int) $row[sprintf('team_%s_points', $letter)]];
    }

    /** As hours and minutes: the match page shows both. */
    private static function minutes(int $minutes): DateInterval
    {
        return new DateTimeImmutable('@0')->diff(new DateTimeImmutable('@' . 60 * $minutes));
    }
}
