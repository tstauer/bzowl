<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\MatchOutcomeEnum;
use DateInterval;

/**
 * ELO Rating Calculator for team matches
 *
 * Algorithm ported from the legacy system, rounding rule adopted 2026-09-22:
 * - Win probability: prob = 1.0 / (1 + 10^((ratingB - ratingA) / ratingDivisor))
 * - Score: 1 for win, 0.5 for draw, 0 for loss (shared rule: MatchOutcomeEnum)
 * - Rating change: diff = kFactor * (score - prob)
 * - Duration adjustment: the change scales proportionally to the match length
 *   relative to the configured full-score duration (applied before rounding)
 * - Rounding: changes round to the nearest integer (0.5 away from zero), so
 *   the applied change never deviates more than half a point from the ideal
 *   value; any non-zero expectation gap moves the rating by at least one point
 * - New ratings: ratingA = oldA + diff, ratingB = oldB - diff
 *
 * Player ratings reuse the same rule set: a player's rating is pitted against
 * the opposing side's average player rating (calculatePlayerRatingChange).
 * Unlike the pairwise team exchange, player updates are not zero-sum — each
 * participant is updated independently against the opponent average.
 *
 * All league constants live in EloParameters (wired in config/services.yaml).
 *
 * @link https://en.wikipedia.org/wiki/Elo_rating_system
 */
final readonly class EloCalculator
{
    public function __construct(
        private EloParameters $parameters,
    ) {
    }

    /**
     * Calculate new ELO ratings after a match
     *
     * @param int $ratingA Current rating of team A
     * @param int $ratingB Current rating of team B
     * @param int $scoreA Points scored by team A
     * @param int $scoreB Points scored by team B
     * @param DateInterval $duration Match duration
     * @return array{ratingA: int, ratingB: int, change: int} New ratings and the change amount
     */
    public function calculateNewRatings(
        int $ratingA,
        int $ratingB,
        int $scoreA,
        int $scoreB,
        DateInterval $duration
    ): array {
        $probability = $this->expectedScore($ratingA, $ratingB);
        $matchScore = MatchOutcomeEnum::fromScores($scoreA, $scoreB)->score();

        $change = $this->scaledRoundedChange($matchScore, $probability, $duration);

        return [
            'ratingA' => $ratingA + $change,
            'ratingB' => $ratingB - $change,
            'change' => $change,
        ];
    }

    /**
     * Rating change for one player: their own rating against the opposing
     * side's average player rating (the established approach for team games).
     * Returns the signed change only; the caller stores old/new per participation.
     */
    public function calculatePlayerRatingChange(
        int $playerRating,
        float $opponentAverageRating,
        int $scoreOwn,
        int $scoreOpponent,
        DateInterval $duration
    ): int {
        $probability = $this->expectedScore($playerRating, $opponentAverageRating);
        $matchScore = MatchOutcomeEnum::fromScores($scoreOwn, $scoreOpponent)->score();

        return $this->scaledRoundedChange($matchScore, $probability, $duration);
    }

    /**
     * Win probability of A over B for the given ratings.
     */
    private function expectedScore(float $ratingA, float $ratingB): float
    {
        return 1.0 / (1 + pow(10, ($ratingB - $ratingA) / $this->parameters->ratingDivisor));
    }

    /**
     * K * (score - probability), scaled by the match duration and rounded by
     * the shared rule (nearest integer, one-point minimum for non-zero gaps).
     */
    private function scaledRoundedChange(float $matchScore, float $probability, DateInterval $duration): int
    {
        $ratingChange = $this->parameters->kFactor * ($matchScore - $probability);
        $ratingChange *= $this->parameters->durationFactor($duration);

        return $this->roundRatingChange($ratingChange);
    }

    /**
     * Rounds to the nearest integer (0.5 rounds away from zero) with a
     * one-point minimum for non-zero changes: an expected win can never yield
     * a zero change, and even the shortest rated match moves the rating.
     * Nearest-integer rounding keeps the applied change within half a point
     * of the ideal (unrounded) change — the previous truncation rule shrunk
     * every exchange toward zero, which drifted the integer ratings away
     * from the ideal trajectory.
     */
    private function roundRatingChange(float $change): int
    {
        if ($change !== 0.0 && abs($change) < 1.0) {
            return $change > 0 ? 1 : -1;
        }

        return (int) round($change);
    }

    /**
     * Get the default starting rating for new teams and players
     */
    public function getDefaultRating(): int
    {
        return $this->parameters->defaultRating;
    }
}
