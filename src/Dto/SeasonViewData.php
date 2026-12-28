<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SeasonPeriodEnum;

final readonly class SeasonViewData
{
    public function __construct(
        public string $slug,
        public SeasonPeriodEnum $period,
        public int $year,
        public bool $isRunning,
        public ?string $previousSlug,
        public ?string $nextSlug,
        public int $pointsWin,
        public int $pointsDraw,
        public int $pointsLoss,
        /** @var list<SeasonStandingRowViewData> */
        public array $standings,
        /** @var list<SeasonPlayerActivityViewData> */
        public array $players,
        public int $officialMatches,
        public int $funMatches,
        /** @var list<SeasonMapViewData> */
        public array $maps,
    ) {
    }

    public function activeTeams(): int
    {
        return count($this->standings);
    }

    public function activePlayers(): int
    {
        return count($this->players);
    }
}
