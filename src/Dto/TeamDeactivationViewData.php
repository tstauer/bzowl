<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * What deactivating a team does, for the page that asks: who leaves, who
 * loses the captaincy, how many matches stay, and whose invitation ends.
 */
final readonly class TeamDeactivationViewData
{
    /**
     * @param list<array{id: int, name: string}> $members the captain first, then by name
     * @param list<array{id: int, name: string}> $invited by name
     */
    public function __construct(
        public array $members,
        public ?string $captainName,
        public int $matchCount,
        public array $invited,
    ) {
    }
}
