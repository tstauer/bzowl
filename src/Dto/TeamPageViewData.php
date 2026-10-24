<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\TeamMatchSortEnum;
use DateTimeImmutable;

/**
 * The team page beyond the team itself (App\Service\TeamFormService): the
 * team's form like on the home page, the match list, every match for the
 * ledger under the rating line, and the record against each opponent. The
 * same for every viewer; the per-viewer parts load in lazy frames.
 */
final readonly class TeamPageViewData
{
    /**
     * @param YourTeamViewData $form rating, place, record, and rating line; its lastMatches is empty here
     * @param array<int, int> $memberRatings current rating per member id; members without a rated match have the start rating
     * @param list<TeamMatchRowViewData> $matches the current page of the match list, in the order of $sort
     * @param list<TeamMatchRowViewData> $ledger every match, most recently played first
     * @param list<TeamOpponentRecordViewData> $opponents most matches first, then by name
     * @param TeamOpponentRecordViewData $opponentTotals the sums over all opponents; its name is empty
     * @param int $activityDays how far back the activity looks (App\Service\ActivityScore), for the sentence that explains it
     * @param int $activityMinutes the minutes of match time per activity point
     */
    public function __construct(
        public YourTeamViewData $form,
        public ?DateTimeImmutable $foundedAt,
        public ?DateTimeImmutable $lastPlayedAt,
        public array $memberRatings,
        public array $matches,
        public PaginationViewData $pagination,
        public TeamMatchSortEnum $sort,
        public array $ledger,
        public array $opponents,
        public TeamOpponentRecordViewData $opponentTotals,
        public int $activityDays,
        public int $activityMinutes,
    ) {
    }

    /**
     * The order a click on the heading of $column ("no" or "played") asks
     * for: the other direction when the list is sorted by it, otherwise
     * newest first.
     */
    public function sortFor(string $column): TeamMatchSortEnum
    {
        return TeamMatchSortEnum::toggle($column, $this->sort);
    }
}
