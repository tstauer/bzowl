<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

/**
 * The players on one team colour before a match starts.
 */
final readonly class LineupTeamData
{
    /**
     * @param list<PlayerData> $players
     */
    public function __construct(
        public string $color,
        public array $players,
    ) {
    }
}
