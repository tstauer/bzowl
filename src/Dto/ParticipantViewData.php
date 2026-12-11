<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A player in a match, or who entered or edited it. Players of a rated match
 * carry their rating before and after it; everyone else has none.
 */
final readonly class ParticipantViewData
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $oldRating = null,
        public ?int $newRating = null,
    ) {
    }

    /** The signed movement; null when the match did not rate this player. */
    public function ratingChange(): ?int
    {
        if ($this->oldRating === null || $this->newRating === null) {
            return null;
        }

        return $this->newRating - $this->oldRating;
    }
}
