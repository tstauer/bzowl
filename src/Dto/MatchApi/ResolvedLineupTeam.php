<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

use App\Entity\TeamEntity;

/**
 * What stands on a team colour: a league team, or nobody's team.
 */
final readonly class ResolvedLineupTeam
{
    /**
     * @param TeamEntity|null $team the league team all players of the colour are members of;
     *                              null when the side is the plain colour
     */
    public function __construct(
        public string $color,
        public ?TeamEntity $team,
    ) {
    }
}
