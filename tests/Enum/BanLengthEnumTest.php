<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\BanLengthEnum;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * When a ban ends: a length counts from the moment of the ban, a last day
 * ends when that day is over in UTC.
 */
final class BanLengthEnumTest extends TestCase
{
    #[TestWith(['1w', '2026-10-04 18:30:00'])]
    #[TestWith(['2w', '2026-10-11 18:30:00'])]
    // A calendar month, not 30 days.
    #[TestWith(['1m', '2026-10-27 18:30:00'])]
    #[TestWith(['3m', '2026-12-27 18:30:00'])]
    public function testALengthCountsFromNow(string $length, string $expected): void
    {
        $now = new DateTimeImmutable('2026-09-27 18:30:00 UTC');

        self::assertEquals(new DateTimeImmutable($expected . ' UTC'), BanLengthEnum::from($length)->endsAt($now, null));
    }

    // A day the month does not have runs on into the next one, as the browser counts
    // (assets/controllers/ban_end_controller.js).
    public function testAMonthFromThe31stRunsIntoTheNextMonth(): void
    {
        $endsAt = BanLengthEnum::ONE_MONTH->endsAt(new DateTimeImmutable('2027-01-31 18:30:00 UTC'), null);

        self::assertEquals(new DateTimeImmutable('2027-03-03 18:30:00 UTC'), $endsAt);
    }

    public function testNoEndHasNone(): void
    {
        self::assertNull(BanLengthEnum::NO_END->endsAt(new DateTimeImmutable('2026-09-27 UTC'), null));
    }

    public function testALastDayEndsWhenThatDayIsOverInUtc(): void
    {
        // The browser sends the date alone; whatever zone it came in, the day counts.
        $lastDay = new DateTimeImmutable('2026-10-25 00:00:00', new \DateTimeZone('Europe/Berlin'));

        $endsAt = BanLengthEnum::UNTIL_DATE->endsAt(new DateTimeImmutable('2026-09-27 UTC'), $lastDay);

        self::assertEquals(new DateTimeImmutable('2026-10-26 00:00:00 UTC'), $endsAt);
    }
}
