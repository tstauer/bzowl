<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;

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
     * The order a click on the heading of $column asks for, seen from this
     * order: the other direction when the list is sorted by that column,
     * otherwise newest first.
     */
    public function toggle(string $column): self
    {
        if ($this->column() === $column) {
            return self::from($column . '-' . ($this->isDescending() ? 'asc' : 'desc'));
        }

        return self::from($column . '-desc');
    }

    /** The start of the line above the list: the order itself, in bold. */
    public function lead(): TranslatableMessage
    {
        return new TranslatableMessage(match ($this) {
            self::NUMBER_DESC => 'match.label.sorted_number_desc',
            self::NUMBER_ASC => 'match.label.sorted_number_asc',
            self::PLAYED_DESC => 'match.label.sorted_played_desc',
            self::PLAYED_ASC => 'match.label.sorted_played_asc',
        });
    }

    /** The rest of that line: what the numbers mean in this order. */
    public function line(): TranslatableMessage
    {
        return new TranslatableMessage(match ($this) {
            self::NUMBER_DESC => 'match.help.sort_number_desc',
            self::NUMBER_ASC => 'match.help.sort_number_asc',
            self::PLAYED_DESC => 'match.help.sort_played_desc',
            self::PLAYED_ASC => 'match.help.sort_played_asc',
        });
    }

    /** What screen readers hear once the list has arrived in this order. */
    public function announcement(): TranslatableMessage
    {
        return new TranslatableMessage(match ($this) {
            self::NUMBER_DESC => 'match.message.sorted_number_desc',
            self::NUMBER_ASC => 'match.message.sorted_number_asc',
            self::PLAYED_DESC => 'match.message.sorted_played_desc',
            self::PLAYED_ASC => 'match.message.sorted_played_asc',
        });
    }
}
