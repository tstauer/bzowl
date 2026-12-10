<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * The team list's two tabs (design/daylight teams, teams-inactive): active
 * teams ranked by rating, the others by their latest match, never played last.
 */
final readonly class TeamListViewData
{
    /**
     * @param list<TeamListEntryViewData> $active
     * @param list<TeamListEntryViewData> $inactive
     */
    public function __construct(
        public array $active,
        public array $inactive,
    ) {
    }
}
