<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * The home page's "Your team" block for a player still on a deactivated team:
 * no numbers, only what the way out needs (the leave page).
 */
final readonly class DeactivatedTeamViewData
{
    public function __construct(
        public int $teamId,
        public string $teamName,
    ) {
    }
}
