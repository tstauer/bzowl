<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class SeasonMapViewData
{
    public function __construct(
        public int $position,
        public string $name,
        public int $officialMatches,
        public int $funMatches,
    ) {
    }

    public function matches(): int
    {
        return $this->officialMatches + $this->funMatches;
    }
}
