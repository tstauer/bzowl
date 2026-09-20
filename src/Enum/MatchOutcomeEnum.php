<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Outcome of a two-team match from the first team's perspective.
 *
 * Pairwise counterpart of the list-based ranking in App\Service\MatchRanking:
 * both encode the same "who won" rule so views and ELO ratings cannot drift apart.
 */
enum MatchOutcomeEnum: string
{
    case WIN = 'win';
    case DRAW = 'draw';
    case LOSS = 'loss';

    public static function fromScores(int $scoreA, int $scoreB): self
    {
        return match (true) {
            $scoreA > $scoreB => self::WIN,
            $scoreA === $scoreB => self::DRAW,
            default => self::LOSS,
        };
    }

    /**
     * ELO match score: 1.0 for a win, 0.5 for a draw, 0.0 for a loss.
     */
    public function score(): float
    {
        return match ($this) {
            self::WIN => 1.0,
            self::DRAW => 0.5,
            self::LOSS => 0.0,
        };
    }
}
