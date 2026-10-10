<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Season standings from match scores.
 *
 * Computed from the matches every time instead of being stored, so standings
 * can never go stale when a match is entered late, corrected, or deleted.
 * Who won or drew comes from MatchRanking, the single source of truth that the
 * match pages and the ELO rating share.
 */
final readonly class SeasonStandingsCalculator
{
    public function __construct(
        private MatchRanking $matchRanking,
        private SeasonParameters $parameters,
    ) {
    }

    /**
     * @param iterable<array<int, int>> $matches per match: team id => score
     * @return list<SeasonStanding> best first; teams equal on points, wins, and
     *                              draws share a position (1, 1, 3, …)
     */
    public function calculate(iterable $matches): array
    {
        /** @var array<int, array{wins: int, draws: int, losses: int}> $tally */
        $tally = [];

        foreach ($matches as $scoresByTeam) {
            // A result without an opponent is neither a win nor a loss.
            if (count($scoresByTeam) < 2) {
                continue;
            }

            $scores = array_values($scoresByTeam);
            $isDraw = $this->matchRanking->isDraw($scores);
            $winnerIndexes = $this->matchRanking->winnerIndexes($scores);

            foreach (array_keys($scoresByTeam) as $index => $teamId) {
                $tally[$teamId] ??= ['wins' => 0, 'draws' => 0, 'losses' => 0];
                $outcome = match (true) {
                    $isDraw => 'draws',
                    in_array($index, $winnerIndexes, true) => 'wins',
                    default => 'losses',
                };
                $tally[$teamId][$outcome]++;
            }
        }

        $rows = [];
        foreach ($tally as $teamId => $results) {
            $rows[] = [
                'teamId' => $teamId,
                'points' => $results['wins'] * $this->parameters->pointsWin
                    + $results['draws'] * $this->parameters->pointsDraw
                    + $results['losses'] * $this->parameters->pointsLoss,
                ...$results,
            ];
        }

        // A win is the stronger result, then a draw (it is not a loss). The team
        // id only keeps the order stable; callers list equal teams by name.
        usort($rows, static fn(array $a, array $b): int => [$b['points'], $b['wins'], $b['draws'], $a['teamId']]
            <=> [$a['points'], $a['wins'], $a['draws'], $b['teamId']]);

        $standings = [];
        $previousKey = null;
        $position = 0;
        foreach ($rows as $index => $row) {
            $key = [$row['points'], $row['wins'], $row['draws']];
            if ($key !== $previousKey) {
                $position = $index + 1;
                $previousKey = $key;
            }

            $standings[] = new SeasonStanding(
                $row['teamId'],
                $position,
                $row['wins'] + $row['draws'] + $row['losses'],
                $row['wins'],
                $row['draws'],
                $row['losses'],
                $row['points'],
            );
        }

        return $standings;
    }
}
