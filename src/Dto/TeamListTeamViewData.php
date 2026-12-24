<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * A team as the team lists show it. Only what their tables need, the same for
 * every viewer; the team page has TeamViewData.
 */
final readonly class TeamListTeamViewData
{
    public function __construct(
        public int $id,
        public string $name,
        public int $score,
        /** Null on the list of deactivated teams, which has no such column. */
        public ?float $activity = null,
        /** Null on the list of deactivated teams, which has no such column. */
        public ?int $memberCount = null,
        /** Null for active teams, and for teams deactivated before 2026-12-10. */
        public ?DateTimeImmutable $deactivatedAt = null,
    ) {
    }
}
