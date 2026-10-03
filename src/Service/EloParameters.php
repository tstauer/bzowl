<?php

declare(strict_types=1);

namespace App\Service;

use DateInterval;
use DateTimeImmutable;

/**
 * League rules for the ELO rating system. Values are wired from container
 * parameters (see config/services.yaml), so a league can tune the system per
 * deployment without touching code.
 *
 * Duration scaling is proportional and deliberately uncapped (product decision
 * 2026-09): a match lasting the full-score duration counts 100 %, shorter and
 * longer matches scale linearly (20 of 30 minutes = 2/3, 45 minutes = 1.5×).
 * Even a very short match keeps a non-zero factor, so the teams can see that
 * playing it affected their rating (via the one-point minimum in
 * EloCalculator::roundRatingChange()).
 */
final readonly class EloParameters
{
    public function __construct(
        public int $defaultRating = 1200,
        public int $kFactor = 50,
        public float $ratingDivisor = 400.0,
        public int $fullScoreDurationMinutes = 30,
    ) {
    }

    /**
     * Rating-change multiplier for a match duration: minutes / full-score
     * duration, uncapped. The whole duration counts, days and seconds included;
     * the match form decides how precisely referees can enter it. Zero-length
     * matches score nothing.
     */
    public function durationFactor(DateInterval $duration): float
    {
        // Measure from a fixed UTC moment, so the result never depends on the current date or on daylight saving time.
        $start = new DateTimeImmutable('@0');
        $minutes = ($start->add($duration)->getTimestamp() - $start->getTimestamp()) / 60;
        if ($minutes <= 0) {
            return 0.0;
        }

        return $minutes / $this->fullScoreDurationMinutes;
    }
}
