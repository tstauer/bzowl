<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\TeamMatchSortEnum;

/**
 * What the player page shows beyond the player (App\Service\TeamFormService):
 * their form, and one page of the matches they were in the line-up of, each
 * seen from the team they played for, with the player's own rating change.
 */
final readonly class PlayerPageViewData
{
    /**
     * @param list<TeamMatchRowViewData> $matches this page, in the order of $sort; each row carries its side
     */
    public function __construct(
        public PlayerFormViewData $form,
        public array $matches,
        public PaginationViewData $pagination,
        public TeamMatchSortEnum $sort,
    ) {
    }
}
