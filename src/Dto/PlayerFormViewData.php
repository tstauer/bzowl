<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A player's form on their page (App\Service\TeamFormService): the record of
 * the matches they were in the line-up of, their rating, and the rating line.
 * The line's fields have YourTeamViewData's names, as one template draws both
 * (templates/pages/home/_rating_line.html.twig).
 */
final readonly class PlayerFormViewData
{
    /**
     * @param list<RatingLineViewData> $ratingLines the line in every size, smallest first; empty with fewer than two rated matches
     * @param list<TeamMatchRowViewData> $lineMatches the rated matches in played order, one per step of the line (its tooltips); empty without a line
     */
    public function __construct(
        public int $rating,
        public int $startRating,
        public TeamRecordViewData $record,
        public int $ratedMatches,
        public array $ratingLines,
        public array $lineMatches,
    ) {
    }
}
