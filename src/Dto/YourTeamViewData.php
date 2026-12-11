<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * The home page's "Your team" block (App\Service\TeamFormService): the
 * viewer's team with its rating and place, its record, the rating line, and
 * the last matches it played.
 */
final readonly class YourTeamViewData
{
    /**
     * @param list<RatingLineViewData> $ratingLines the line in every size, smallest first (RatingLineBuilder::SIZES); empty with fewer than two rated matches
     * @param list<TeamMatchRowViewData> $lastMatches newest played first, at most TeamFormService::LAST_MATCHES
     * @param list<TeamMatchRowViewData> $lineMatches the rated matches in played order, one per step of the line (its tooltips); empty without a line
     */
    public function __construct(
        public int $teamId,
        public string $teamName,
        public int $rating,
        public int $startRating,
        /** Null when the team is not ranked: inactive or deactivated. */
        public ?int $rank,
        public int $rankedTeams,
        public TeamRecordViewData $record,
        public int $ratedMatches,
        public array $ratingLines,
        public array $lastMatches,
        public int $totalMatches,
        public array $lineMatches = [],
    ) {
    }
}
