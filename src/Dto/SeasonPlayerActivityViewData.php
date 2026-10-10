<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class SeasonPlayerActivityViewData
{
    public function __construct(
        public int $position,
        public int $userId,
        public string $username,
        public float $activity,
        public int $officialMatches,
        public int $funMatches,
    ) {
    }
}
