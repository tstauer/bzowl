<?php

declare(strict_types=1);

namespace App\Dto;

use DateInterval;
use DateTimeImmutable;

final readonly class MatchViewData
{
    public function __construct(
        public int $id,
        public DateTimeImmutable $timestamp,
        public DateInterval $duration,
        /** @var <int, MatchResultViewData> */
        public array $matchResults,
    ) {
    }
}
