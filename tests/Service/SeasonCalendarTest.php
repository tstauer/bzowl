<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\SeasonPeriodEnum;
use App\Service\Season;
use App\Service\SeasonCalendar;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SeasonCalendarTest extends TestCase
{
    private SeasonCalendar $calendar;

    protected function setUp(): void
    {
        $this->calendar = new SeasonCalendar();
    }

    public function testListsEverySeasonFromTheFirstMatchToNowNewestFirst(): void
    {
        $seasons = $this->calendar->seasonsSince(
            new DateTimeImmutable('2025-11-20T18:00:00+00:00'),
            new DateTimeImmutable('2026-05-02T12:00:00+00:00'),
        );

        $this->assertSame(['spring-2026', 'winter-2026', 'fall-2025'], array_map(
            static fn(Season $season): string => $season->slug(),
            $seasons,
        ));
    }

    public function testALeagueWithoutMatchesStillHasTheCurrentSeason(): void
    {
        $seasons = $this->calendar->seasonsSince(null, new DateTimeImmutable('2026-05-02T12:00:00+00:00'));

        $this->assertSame(['spring-2026'], array_map(static fn(Season $season): string => $season->slug(), $seasons));
    }

    public function testCurrentSeason(): void
    {
        $current = $this->calendar->current(new DateTimeImmutable('2026-10-05T09:00:00+00:00'));

        $this->assertTrue($current->equals(new Season(SeasonPeriodEnum::FALL, 2026)));
    }

    public function testSeasonsOfThePlayedHistoryAreAvailable(): void
    {
        $firstMatch = new DateTimeImmutable('2025-11-20T18:00:00+00:00');
        $now = new DateTimeImmutable('2026-05-02T12:00:00+00:00');

        $this->assertTrue($this->calendar->isAvailable(new Season(SeasonPeriodEnum::FALL, 2025), $firstMatch, $now));
        $this->assertTrue($this->calendar->isAvailable(new Season(SeasonPeriodEnum::SPRING, 2026), $firstMatch, $now));
    }

    /**
     * Seasons before the league's first match or after today would be empty
     * pages without end; they do not exist.
     */
    public function testSeasonsBeforeTheFirstMatchOrInTheFutureAreNotAvailable(): void
    {
        $firstMatch = new DateTimeImmutable('2025-11-20T18:00:00+00:00');
        $now = new DateTimeImmutable('2026-05-02T12:00:00+00:00');

        $this->assertFalse($this->calendar->isAvailable(new Season(SeasonPeriodEnum::SUMMER, 2025), $firstMatch, $now));
        $this->assertFalse($this->calendar->isAvailable(new Season(SeasonPeriodEnum::SUMMER, 2026), $firstMatch, $now));
    }
}
