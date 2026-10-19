<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * One row of "Last 3 matches played", seen from one team: "Won 5:3 against
 * X" for two teams, "1st of 3 with …" for more.
 */
final readonly class TeamMatchRowViewData
{
    public const string OUTCOME_WON = 'won';
    public const string OUTCOME_DRAWN = 'drawn';
    public const string OUTCOME_LOST = 'lost';
    /** More than two teams: the place counts, not won or lost. */
    public const string OUTCOME_PLACE = 'place';
    /** An old match with only this team's result: no opponent, no outcome. */
    public const string OUTCOME_SINGLE = 'single';

    /**
     * @param list<array{id: int, name: string}> $opponents the other teams, in recorded order
     * @param int|null $change the rating change; null when the match was not rated
     * @param int|null $ratingAfter the rating after the match; null when it was not rated
     */
    public function __construct(
        public int $matchId,
        public DateTimeImmutable $timestamp,
        public string $outcome,
        public int $place,
        public int $teamCount,
        public int $ownScore,
        public ?int $otherScore,
        public array $opponents,
        public bool $fun,
        public ?int $change,
        public ?int $ratingAfter,
    ) {
    }

    public function isRated(): bool
    {
        return $this->ratingAfter !== null;
    }
}
