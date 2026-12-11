<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\TeamMatchSortEnum;

/**
 * The player page's match list (App\Service\TeamFormService): one page of the
 * matches the player was in the line-up of, each seen from the team they
 * played for, with the player's own rating change.
 */
final readonly class PlayerMatchesViewData
{
    /**
     * @param list<TeamMatchRowViewData> $matches this page, in the order of $sort; each row carries its side
     */
    public function __construct(
        public array $matches,
        public PaginationViewData $pagination,
        public TeamMatchSortEnum $sort,
    ) {
    }
}
