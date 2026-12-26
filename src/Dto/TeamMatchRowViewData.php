<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * One match seen from one team: "Won 5:3 against X" for two teams, "1st of
 * 3 with …" for more. Used by "Last 3 matches played" on the home page and
 * by the match list, the ledger, and the opponents on the team page.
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
     * @param list<array{id: int|null, name: string, color: string|null}> $opponents the other sides, in recorded order; the id is null for a side without a league team, named after its color
     * @param int|null $change the rating change; null when the match was not rated
     * @param int|null $ratingAfter the rating after the match; null when it was not rated
     * @param ParticipantViewData|null $enteredBy who entered the match; null where a list does not show it
     * @param DateTimeImmutable|null $enteredAt when the match was entered; null like $enteredBy
     * @param int|null $daysEnteredLate days from the end of the match to its entry, when it was entered late (MatchViewData::lateDays)
     * @param array{id: int|null, name: string, color: string|null}|null $side the side a player played for, on the player page ("Won 5:3 for X against Y"); null on a team's own lists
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
        public ?ParticipantViewData $enteredBy = null,
        public ?DateTimeImmutable $enteredAt = null,
        public ?int $daysEnteredLate = null,
        public ?array $side = null,
    ) {
    }

    public function isRated(): bool
    {
        return $this->ratingAfter !== null;
    }
}
