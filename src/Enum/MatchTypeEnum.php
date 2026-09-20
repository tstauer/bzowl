<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What a match counts for. Stored as a string on bzowl_match; the backed values
 * are stable storage identifiers (renaming them is a data migration).
 *
 * Product decision 2026-09: fun matches are consequence-free — they never move
 * the team rating. A "special" type can be added later as a single case here.
 */
enum MatchTypeEnum: string
{
    case OFFICIAL = 'official';
    case FUN = 'fun';

    /**
     * Whether the match feeds the ELO team rating. The rating chain and every
     * rating lookup rely on this, so fun matches can never leak into a score.
     */
    public function isRated(): bool
    {
        return match ($this) {
            self::OFFICIAL => true,
            self::FUN => false,
        };
    }
}
