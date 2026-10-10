<?php

declare(strict_types=1);

namespace App\Service;

/**
 * One team's line in a season's standings.
 */
final readonly class SeasonStanding
{
    public function __construct(
        public int $teamId,
        public int $position,
        public int $played,
        public int $wins,
        public int $draws,
        public int $losses,
        public int $points,
    ) {
    }
}
