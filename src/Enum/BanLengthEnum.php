<?php

declare(strict_types=1);

namespace App\Enum;

use DateTimeImmutable;
use DateTimeZone;

/**
 * How long a ban runs, as the ban page offers it: a length from now, no end,
 * or until a last day.
 */
enum BanLengthEnum: string
{
    case ONE_WEEK = '1w';
    case TWO_WEEKS = '2w';
    case ONE_MONTH = '1m';
    case THREE_MONTHS = '3m';
    case NO_END = 'none';
    case UNTIL_DATE = 'date';

    /**
     * The first moment the ban no longer runs. A length counts from now, a
     * month as a calendar month. A last day ends when that day is over in
     * UTC: the same moment for everyone, whatever their zone.
     */
    public function endsAt(DateTimeImmutable $now, ?DateTimeImmutable $lastDay): ?DateTimeImmutable
    {
        return match ($this) {
            self::ONE_WEEK => $now->modify('+1 week'),
            self::TWO_WEEKS => $now->modify('+2 weeks'),
            self::ONE_MONTH => $now->modify('+1 month'),
            self::THREE_MONTHS => $now->modify('+3 months'),
            self::NO_END => null,
            self::UNTIL_DATE => $lastDay === null ? null
                : new DateTimeImmutable($lastDay->format('Y-m-d'), new DateTimeZone('UTC'))->modify('+1 day'),
        };
    }
}
