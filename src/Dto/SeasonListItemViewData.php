<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SeasonPeriodEnum;

final readonly class SeasonListItemViewData
{
    public function __construct(
        public string $slug,
        public SeasonPeriodEnum $period,
        public int $year,
        public int $officialMatches,
        /** @var list<string> every team in first place; more than one when they share it */
        public array $winners,
        public ?int $winnerPoints,
    ) {
    }
}
