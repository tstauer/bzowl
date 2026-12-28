<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The parts a date is written in. A line may break between two parts and never
 * inside one (docs/design/daylight.md, "Dates day first"). The names say what a
 * part is, not where it stands: another language may put the clock first.
 */
enum DatePartEnum: string
{
    // "Sat 26 Sep 2026," – the day, with what leads over to the clock.
    case DATE = 'date';
    // "19:30 UTC+2" – the time of day with its zone.
    case CLOCK = 'clock';
}
