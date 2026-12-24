<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/** One team on the team list, with what its tab shows beyond the team itself. */
final readonly class TeamListEntryViewData
{
    public function __construct(
        public TeamListTeamViewData $team,
        /** Its latest match of any type; null if it never played. */
        public ?DateTimeImmutable $lastMatchAt,
        public ?DateTimeImmutable $foundedAt,
        /** Its place on the Active tab (equal ratings share it); null on the Inactive tab. */
        public ?int $rank = null,
    ) {
    }
}
