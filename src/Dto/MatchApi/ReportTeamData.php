<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

/**
 * One side of a reported match.
 */
final readonly class ReportTeamData
{
    /**
     * @param int|null         $teamId  the league team, as the lineup check answered it;
     *                                  null for a plain colour without a team
     * @param int              $score   the side's captures, as the game server counted them
     * @param list<PlayerData> $players who counts as a player of this side; may be empty
     */
    public function __construct(
        public string $color,
        public ?int $teamId,
        public int $score,
        public array $players,
    ) {
    }
}
