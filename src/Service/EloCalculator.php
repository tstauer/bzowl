<?php

declare(strict_types=1);

namespace App\Service;

use DateInterval;

/**
 * ELO Rating Calculator for team matches
 *
 * Algorithm ported from the legacy system:
 * - Win probability: prob = 1.0 / (1 + 10^((ratingB - ratingA) / 400.0))
 * - Score: 1 for win, 0.5 for draw, 0 for loss
 * - Rating change: diff = 50 * (score - prob)
 * - Duration adjustment: 20-minute matches get 2/3 of the points
 * - New ratings: ratingA = oldA + diff, ratingB = oldB - diff
 *
 * @link https://en.wikipedia.org/wiki/Elo_rating_system
 */
final readonly class EloCalculator
{
    private const int DEFAULT_RATING = 1200;
    private const int K_FACTOR = 50;
    private const float RATING_DIVISOR = 400.0;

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
        $probability = 1.0 / (1 + pow(10, ($ratingB - $ratingA) / self::RATING_DIVISOR));

        // Determine match result score (1 = A wins, 0.5 = draw, 0 = B wins)
        $matchScore = $this->getMatchScore($scoreA, $scoreB);

        // Calculate base rating change
        $ratingChange = (int) floor(self::K_FACTOR * ($matchScore - $probability));

        // Apply duration adjustment (20-minute matches get 2/3 points)
        $totalMinutes = ($duration->h * 60) + $duration->i;
        if ($totalMinutes === 20) {
            $ratingChange = (int) (($ratingChange * 2) / 3);
        }

        // Calculate new ratings
        $newRatingA = $ratingA + $ratingChange;
        $newRatingB = $ratingB - $ratingChange;

        return [
            'ratingA' => $newRatingA,
            'ratingB' => $newRatingB,
            'change' => $ratingChange,
        ];
    }

    /**
     * Get the match score based on result
     *
     * @param int $scoreA Team A's score
     * @param int $scoreB Team B's score
     * @return float 1.0 for A win, 0.5 for draw, 0.0 for B win
     */
    private function getMatchScore(int $scoreA, int $scoreB): float
    {
        if ($scoreA > $scoreB) {
            return 1.0; // Team A wins
        }

        if ($scoreA === $scoreB) {
            return 0.5; // Draw
        }

        return 0.0; // Team B wins
    }

    /**
     * Get the default starting rating for new teams
     */
    public function getDefaultRating(): int
    {
        return self::DEFAULT_RATING;
    }
}
