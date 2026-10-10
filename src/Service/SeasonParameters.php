<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Points a team earns per match in the season standings. Wired from container
 * parameters (see config/services.yaml), so a league can choose its own scale
 * without touching code.
 *
 * The defaults give a loss one point: showing up for a match is worth more
 * than not playing at all.
 */
final readonly class SeasonParameters
{
    public function __construct(
        public int $pointsWin = 4,
        public int $pointsDraw = 2,
        public int $pointsLoss = 1,
    ) {
    }
}
