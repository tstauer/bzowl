<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The orders of the match list on the team page. Newest entry first is the
 * default: the number counts up as matches are entered, so a match entered
 * late shows up on top, with the date it was played.
 */
enum TeamMatchSortEnum: string
{
    case NUMBER_DESC = 'no-desc';
    case NUMBER_ASC = 'no-asc';
    case PLAYED_DESC = 'played-desc';
    case PLAYED_ASC = 'played-asc';

    /** "no" or "played": the column this order sorts. */
    public function column(): string
    {
        return match ($this) {
            self::NUMBER_DESC, self::NUMBER_ASC => 'no',
            self::PLAYED_DESC, self::PLAYED_ASC => 'played',
        };
    }

    public function isDescending(): bool
    {
        return $this === self::NUMBER_DESC || $this === self::PLAYED_DESC;
    }

    /**
     * The order a click on a column heading asks for: the other direction
     * when the list is sorted by that column, otherwise newest first.
     */
    public static function toggle(string $column, self $current): self
    {
        if ($current->column() === $column) {
            return self::from($column . '-' . ($current->isDescending() ? 'asc' : 'desc'));
        }

        return self::from($column . '-desc');
    }
}
