<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class MatchResultViewData
{
    /**
     * @param int|null $teamId null for a side without a league team
     * @param string $teamName what to call the side: its team, or its color ("Red") without one
     * @param list<ParticipantViewData> $participants
     * @param int $rank 1-based standing within the match; tied scores share a rank (1, 1, 3, …)
     * @param bool $isWinner true for every rank-1 result unless the whole match is a draw
     * @param int|null $oldRating team rating before this match; null when no rating was recorded
     *                            (fun matches, legacy rows, n > 2 — see MatchRatingService)
     * @param int|null $newRating team rating after this match; always null together with $oldRating
     */
    public function __construct(
        public ?int $teamId,
        public string $teamName,
        public int $score,
        public ?string $teamColor,
        public array $participants = [],
        public int $rank = 1,
        public bool $isWinner = false,
        public ?int $oldRating = null,
        public ?int $newRating = null,
    ) {
    }

    /**
     * Signed rating movement caused by this match; null when no rating data was
     * recorded. Zero is a legitimate value (equal-rating draw, zero-duration
     * match) and must stay distinguishable from "unrated".
     */
    public function ratingChange(): ?int
    {
        if ($this->oldRating === null || $this->newRating === null) {
            return null;
        }

        return $this->newRating - $this->oldRating;
    }
}
