<?php

namespace App\Dto;

use DateInterval;
use DateTimeImmutable;

final readonly class MatchResultViewData
{
    public function __construct(
        public int $teamId,
        public string $teamName,
        public int $score,
        public ?string $teamColor,
    ) {
    }
}
