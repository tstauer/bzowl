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
     * @param RatingLineViewData|null $ratingLine wide variant; null with fewer than two rated matches
     * @param RatingLineViewData|null $ratingLineNarrow the same line for phones; null like $ratingLine
     * @param list<TeamMatchRowViewData> $lastMatches newest played first, at most TeamFormService::LAST_MATCHES
     */
    public function __construct(
        public int $teamId,
        public string $teamName,
        public int $rating,
        public int $startRating,
        public int $rank,
        public int $rankedTeams,
        public TeamRecordViewData $record,
        public int $ratedMatches,
        public ?RatingLineViewData $ratingLine,
        public ?RatingLineViewData $ratingLineNarrow,
        public array $lastMatches,
        public int $totalMatches,
    ) {
    }
}
