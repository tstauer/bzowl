<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class SeasonStandingRowViewData
{
    public function __construct(
        public int $position,
        public int $teamId,
        public string $teamName,
        public bool $isDeactivated,
        public int $played,
        public int $wins,
        public int $draws,
        public int $losses,
        public int $points,
        public int $rating,
    ) {
    }
}
