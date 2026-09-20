<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\MatchOutcomeEnum;
use DateInterval;

/**
 * ELO Rating Calculator for team matches
 *
 * Algorithm ported from the legacy system, rounding rule adopted 2026-09:
 * - Win probability: prob = 1.0 / (1 + 10^((ratingB - ratingA) / ratingDivisor))
 * - Score: 1 for win, 0.5 for draw, 0 for loss (shared rule: MatchOutcomeEnum)
 * - Rating change: diff = kFactor * (score - prob)
 * - Duration adjustment: the change scales proportionally to the match length
 *   relative to the configured full-score duration (applied before rounding)
 * - Rounding: any non-zero expectation gap moves the rating by at least one
 *   point; other fractional changes are truncated toward zero (-3.7 becomes -3,
 *   48.1 becomes 48)
 * - New ratings: ratingA = oldA + diff, ratingB = oldB - diff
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
        // Calculate win probability for team A
        $probability = 1.0 / (1 + pow(10, ($ratingB - $ratingA) / $this->parameters->ratingDivisor));

        // Determine match result score (1 = A wins, 0.5 = draw, 0 = B wins)
        $matchScore = MatchOutcomeEnum::fromScores($scoreA, $scoreB)->score();

        // Calculate raw rating change and scale it by the match duration
        $ratingChange = $this->parameters->kFactor * ($matchScore - $probability);
        $ratingChange *= $this->parameters->durationFactor($duration);

        $change = $this->roundRatingChange($ratingChange);

        return [
            'ratingA' => $ratingA + $change,
            'ratingB' => $ratingB - $change,
            'change' => $change,
        ];
    }

    /**
     * A match with an expectation gap always moves the rating by at least one
     * point, so an expected win cannot yield a zero change. Larger changes are
     * truncated toward zero (never inflated by rounding).
     */
    private function roundRatingChange(float $change): int
    {
        if ($change !== 0.0 && abs($change) < 1.0) {
            return $change > 0 ? 1 : -1;
        }

        return (int) $change;
    }

    /**
     * Get the default starting rating for new teams
     */
    public function getDefaultRating(): int
    {
        return $this->parameters->defaultRating;
    }
}
