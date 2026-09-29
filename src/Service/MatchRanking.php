<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Single source of truth for "who won": derives standings, draw state, and winners
 * from a list of match scores. Pure and dependency-free, so every consumer
 * (match views today, team statistics tomorrow) shares the same rules.
 *
 * The pairwise counterpart for ELO ratings is App\Enum\MatchOutcomeEnum.
 */
final readonly class MatchRanking
{
    /**
     * Standard competition ranking: 1 + number of strictly higher scores, so tied
     * teams share a rank (1, 1, 3, …). Works for any number of teams.
     *
     * @param list<int> $scores one score per team, in recorded order
     * @return list<int> rank per team, same order as $scores
     */
    public function ranks(array $scores): array
    {
        return array_map(
            static fn(int $score): int => 1 + count(array_filter($scores, static fn(int $other): bool => $other > $score)),
            $scores,
        );
    }

    /**
     * A draw needs at least two teams that all share the same score.
     * Tied leaders with other teams behind them (e.g. 2:2:-1) are a shared win,
     * not a draw.
     *
     * @param list<int> $scores
     */
    public function isDraw(array $scores): bool
    {
        return count($scores) > 1 && count(array_unique($scores)) === 1;
    }

    /**
     * Indexes of every winning result (shared wins included). Empty for draws and
     * for matches with fewer than two teams — there is no win without an opponent.
     *
     * @param list<int> $scores
     * @return list<int>
     */
    public function winnerIndexes(array $scores): array
    {
        if (count($scores) < 2 || $this->isDraw($scores)) {
            return [];
        }

        $highScore = max($scores);

        return array_keys(array_filter($scores, static fn(int $score): bool => $score === $highScore));
    }
}
