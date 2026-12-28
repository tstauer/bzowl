<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How much of a date the UI shows. Always day first ("Sat, 26 Sep 2026, 19:30 UTC"),
 * never "Sep 26" or ISO. The same styles exist in assets/lib/local_time.js, which
 * turns the UTC text into the viewer's local time; keep both in step.
 */
enum DateStyleEnum: string
{
    // "Sat, 26 Sep 2026, 19:30 UTC" – a single moment: match played, message sent.
    case FULL = 'full';
    // "Sat 26 Sep 2026, 19:30 UTC" – compact for lists. The browser drops the year
    // when it is the viewer's current year.
    case DATETIME = 'datetime';
    // "26 Sep 2026" – the day is enough. The browser drops the current year, too.
    case SHORT = 'short';
    // "Mar 2019" – coarse, e.g. when a player joined.
    case MONTH = 'month';
    // "Sun 4 Oct 2026" – a day ahead, such as when an invitation expires. The
    // browser drops the current year.
    case DAY = 'day';
    // "12 min ago", "yesterday", after a week "21 Sep" – when a player was last seen.
    // Counted from now, so the browser writes it again on every page view.
    case AGO = 'ago';
    // "12 min ago", "yesterday", after a week "8 days ago", "2 months ago" – beside
    // the date itself, which it would otherwise repeat. Ahead "in 3 h", "tomorrow",
    // "in 5 days" – when a pending invitation expires.
    case AGE = 'age';

    /**
     * PHP date() pattern of the date part, without what leads over to a clock:
     * DateTimeFormatter::parts() alone decides that.
     */
    public function datePattern(): string
    {
        return match ($this) {
            self::FULL => 'D, j M Y',
            self::DATETIME, self::DAY => 'D j M Y',
            self::SHORT, self::AGO, self::AGE => 'j M Y',
            self::MONTH => 'M Y',
        };
    }

    /** A time of day is only meaningful together with its time zone label. */
    public function hasTime(): bool
    {
        return match ($this) {
            self::FULL, self::DATETIME => true,
            self::SHORT, self::MONTH, self::DAY, self::AGO, self::AGE => false,
        };
    }
}
