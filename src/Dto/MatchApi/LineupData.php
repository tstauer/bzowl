<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

use App\Enum\MatchTypeEnum;

/**
 * A checked lineup request: who stands on which team colour.
 */
final readonly class LineupData
{
    /**
     * @param list<LineupTeamData> $teams
     */
    public function __construct(
        public MatchTypeEnum $type,
        public array $teams,
    ) {
    }
}
