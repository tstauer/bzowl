<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class MatchResultViewData
{
    /** @param list<ParticipantViewData> $participants */
    public function __construct(
        public int $teamId,
        public string $teamName,
        public int $score,
        public ?string $teamColor,
        public array $participants = [],
    ) {
    }
}
