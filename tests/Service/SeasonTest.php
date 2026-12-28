<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\SeasonPeriodEnum;
use App\Service\Season;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SeasonTest extends TestCase
{
    public function testSeasonStartsAndEndsAtUtcMidnight(): void
    {
        $season = new Season(SeasonPeriodEnum::SPRING, 2026);

        $this->assertSame('2026-04-01T00:00:00+00:00', $season->startsAt->format(DATE_ATOM));
        $this->assertSame('2026-07-01T00:00:00+00:00', $season->endsAt->format(DATE_ATOM));
    }

    public function testFallEndsWhenTheNextYearBegins(): void
    {
        $season = new Season(SeasonPeriodEnum::FALL, 2026);

        $this->assertSame('2027-01-01T00:00:00+00:00', $season->endsAt->format(DATE_ATOM));
    }

    /**
     * The whole last day of a quarter belongs to it: the season ends at the
     * first moment of the next quarter, never at the start of its own last day.
     */
    #[DataProvider('provideMoments')]
    public function testContainingFindsTheSeasonOfAMoment(string $moment, SeasonPeriodEnum $period, int $year): void
    {
        $season = Season::containing(new DateTimeImmutable($moment));

        $this->assertSame($period, $season->period);
        $this->assertSame($year, $season->year);
    }

    public static function provideMoments(): iterable
    {
        yield 'first moment of the year' => ['2026-01-01T00:00:00+00:00', SeasonPeriodEnum::WINTER, 2026];
        yield 'last day of winter, morning' => ['2026-03-31T08:00:00+00:00', SeasonPeriodEnum::WINTER, 2026];
        yield 'last second of winter' => ['2026-03-31T23:59:59+00:00', SeasonPeriodEnum::WINTER, 2026];
        yield 'first moment of spring' => ['2026-04-01T00:00:00+00:00', SeasonPeriodEnum::SPRING, 2026];
        yield 'last second of the year' => ['2026-12-31T23:59:59+00:00', SeasonPeriodEnum::FALL, 2026];
        // League time is UTC: in Berlin it is already April, in UTC still March.
        yield 'local time ahead of UTC' => ['2026-04-01T01:30:00+02:00', SeasonPeriodEnum::WINTER, 2026];
        // In New York it is still March, in UTC already April.
        yield 'local time behind UTC' => ['2026-03-31T22:30:00-04:00', SeasonPeriodEnum::SPRING, 2026];
    }

    public function testContainsUsesAHalfOpenRange(): void
    {
        $season = new Season(SeasonPeriodEnum::WINTER, 2026);

        $this->assertTrue($season->contains(new DateTimeImmutable('2026-01-01T00:00:00+00:00')));
        $this->assertTrue($season->contains(new DateTimeImmutable('2026-03-31T23:59:59+00:00')));
        $this->assertFalse($season->contains(new DateTimeImmutable('2026-04-01T00:00:00+00:00')));
        $this->assertFalse($season->contains(new DateTimeImmutable('2025-12-31T23:59:59+00:00')));
    }

    public function testNeighboursCrossTheYearBoundary(): void
    {
        $fall = new Season(SeasonPeriodEnum::FALL, 2026);
        $winter = new Season(SeasonPeriodEnum::WINTER, 2027);

        $this->assertTrue($fall->next()->equals($winter));
        $this->assertTrue($winter->previous()->equals($fall));
    }

    public function testSlugRoundTrip(): void
    {
        $season = new Season(SeasonPeriodEnum::SUMMER, 2026);

        $this->assertSame('summer-2026', $season->slug());
        $this->assertTrue(Season::fromSlug('summer-2026')?->equals($season));
    }

    #[DataProvider('provideInvalidSlugs')]
    public function testFromSlugRejectsUnknownSeasons(string $slug): void
    {
        $this->assertNull(Season::fromSlug($slug));
    }

    public static function provideInvalidSlugs(): iterable
    {
        yield 'unknown period' => ['autumn-2026'];
        yield 'missing year' => ['summer'];
        yield 'a line break behind it' => ["summer-2026\n"];
        yield 'an end no date can write' => ['fall-9999'];
        yield 'two-digit year' => ['summer-26'];
        yield 'wrong order' => ['2026-summer'];
        yield 'upper case' => ['Summer-2026'];
        yield 'trailing text' => ['summer-2026x'];
        yield 'empty' => [''];
    }

    public function testOrdering(): void
    {
        $spring = new Season(SeasonPeriodEnum::SPRING, 2026);
        $summer = new Season(SeasonPeriodEnum::SUMMER, 2026);

        $this->assertTrue($spring->isBefore($summer));
        $this->assertFalse($summer->isBefore($spring));
        $this->assertFalse($spring->isBefore($spring));
    }

    public function testStartAndEndAreUtcRegardlessOfTheDefaultTimezone(): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');
        try {
            $season = new Season(SeasonPeriodEnum::WINTER, 2026);
        } finally {
            date_default_timezone_set($original);
        }

        $this->assertEquals(new DateTimeZone('UTC'), $season->startsAt->getTimezone());
        $this->assertSame('2026-01-01T00:00:00+00:00', $season->startsAt->format(DATE_ATOM));
    }
}
