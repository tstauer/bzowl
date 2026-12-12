<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * The orders of the player list, one column each. Most recently seen first is
 * the default: the page is for seeing who is around.
 */
enum PlayerSortEnum: string
{
    case CALLSIGN_ASC = 'callsign-asc';
    case CALLSIGN_DESC = 'callsign-desc';
    case TEAM_ASC = 'team-asc';
    case TEAM_DESC = 'team-desc';
    case COUNTRY_ASC = 'country-asc';
    case COUNTRY_DESC = 'country-desc';
    case RATING_DESC = 'rating-desc';
    case RATING_ASC = 'rating-asc';
    case ACTIVITY_DESC = 'activity-desc';
    case ACTIVITY_ASC = 'activity-asc';
    case JOINED_DESC = 'joined-desc';
    case JOINED_ASC = 'joined-asc';
    case SEEN_DESC = 'seen-desc';
    case SEEN_ASC = 'seen-asc';

    public static function getDefault(): self
    {
        return self::SEEN_DESC;
    }

    public function column(): string
    {
        return explode('-', $this->value)[0];
    }

    public function isDescending(): bool
    {
        return str_ends_with($this->value, '-desc');
    }

    /**
     * The order a click on the heading of $column asks for, seen from this
     * order: the other direction when the list is sorted by that column,
     * otherwise names from A to Z, numbers and dates from the highest.
     */
    public function toggle(string $column): self
    {
        $descending = $this->column() === $column
            ? !$this->isDescending()
            : !\in_array($column, ['callsign', 'team', 'country'], true);

        return self::from($column . ($descending ? '-desc' : '-asc'));
    }

    /** The line above the list: the order in words. */
    public function lead(): TranslatableMessage
    {
        return new TranslatableMessage('player.label.sorted_' . str_replace('-', '_', $this->value));
    }

    /** What screen readers hear once the list has arrived in this order. */
    public function announcement(): TranslatableMessage
    {
        return new TranslatableMessage('player.message.sorted', ['order' => $this->lead()]);
    }
}
