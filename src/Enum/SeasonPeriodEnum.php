<?php

declare(strict_types=1);

namespace App\Enum;

use InvalidArgumentException;

/**
 * The quarter of a year a season covers. Seasons follow the calendar, so
 * admins never have to create, close, or recalculate one (product decision
 * 2026-10). The backed values appear in season URLs; renaming them breaks
 * shared links.
 */
enum SeasonPeriodEnum: string
{
    case WINTER = 'winter';
    case SPRING = 'spring';
    case SUMMER = 'summer';
    case FALL = 'fall';

    public static function fromMonth(int $month): self
    {
        return match (true) {
            $month >= 1 && $month <= 3 => self::WINTER,
            $month >= 4 && $month <= 6 => self::SPRING,
            $month >= 7 && $month <= 9 => self::SUMMER,
            $month >= 10 && $month <= 12 => self::FALL,
            default => throw new InvalidArgumentException(sprintf('There is no month %d.', $month)),
        };
    }

    public function firstMonth(): int
    {
        return match ($this) {
            self::WINTER => 1,
            self::SPRING => 4,
            self::SUMMER => 7,
            self::FALL => 10,
        };
    }
}
