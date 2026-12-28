<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\DatePartEnum;
use App\Enum\DateStyleEnum;
use App\Service\DateTimeFormatter;
use App\Tests\Repository\DefaultTimezoneTrait;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A wrong time in a match arrangement means a missed match, so every expectation
 * below is written out by hand instead of being computed the way the code does.
 * The same moments are checked in the browser by tests/e2e/local_time.spec.ts.
 */
final class DateTimeFormatterTest extends TestCase
{
    use DefaultTimezoneTrait;

    // U+2212, the minus the UI uses for negative offsets (and rating changes).
    private const string MINUS = "\u{2212}";

    private DateTimeFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new DateTimeFormatter();
    }

    /** @return iterable<string, array{DateStyleEnum, string}> */
    public static function webStyles(): iterable
    {
        yield 'full' => [DateStyleEnum::FULL, 'Sat, 26 Sep 2026, 23:30 UTC'];
        yield 'datetime' => [DateStyleEnum::DATETIME, 'Sat 26 Sep 2026, 23:30 UTC'];
        yield 'short, no zone without a clock time' => [DateStyleEnum::SHORT, '26 Sep 2026'];
        yield 'month' => [DateStyleEnum::MONTH, 'Sep 2026'];
        yield 'day with its weekday, no clock time' => [DateStyleEnum::DAY, 'Sat 26 Sep 2026'];
    }

    #[DataProvider('webStyles')]
    public function testWebPagesGetUtcDayFirst(DateStyleEnum $style, string $expected): void
    {
        self::assertSame($expected, $this->formatter->format($this->lateSaturdayUtc(), $style));
    }

    /**
     * 23:30 UTC on a Saturday is already Sunday east of UTC: the day must move
     * together with the clock, never on its own.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function viewerZones(): iterable
    {
        yield 'Berlin, summer time: next day' => ['Europe/Berlin', 'Sun, 27 Sep 2026, 01:30 UTC+2'];
        yield 'New York: same day, negative offset' => ['America/New_York', 'Sat, 26 Sep 2026, 19:30 UTC' . self::MINUS . '4'];
        yield 'Tokyo' => ['Asia/Tokyo', 'Sun, 27 Sep 2026, 08:30 UTC+9'];
        yield 'Kolkata: half-hour offset' => ['Asia/Kolkata', 'Sun, 27 Sep 2026, 05:00 UTC+5:30'];
        yield "St. John's: negative half-hour offset" => ['America/St_Johns', 'Sat, 26 Sep 2026, 21:00 UTC' . self::MINUS . '2:30'];
        yield 'Kiritimati: UTC+14, next day' => ['Pacific/Kiritimati', 'Sun, 27 Sep 2026, 13:30 UTC+14'];
        yield 'Etc/UTC is UTC' => ['Etc/UTC', 'Sat, 26 Sep 2026, 23:30 UTC'];
    }

    #[DataProvider('viewerZones')]
    public function testEveryClockTimeCarriesTheOffsetOfItsZone(string $zone, string $expected): void
    {
        self::assertSame($expected, $this->formatter->format($this->lateSaturdayUtc(), DateStyleEnum::FULL, $zone));
    }

    /**
     * When summer time ends, Berlin shows 02:30 twice. Only the offset tells the
     * two moments apart, which is why it is always printed.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function daylightSavingSwitches(): iterable
    {
        yield 'Berlin, autumn: first 02:30' => ['2026-10-25T00:30:00Z', 'Europe/Berlin', 'Sun, 25 Oct 2026, 02:30 UTC+2'];
        yield 'Berlin, autumn: second 02:30' => ['2026-10-25T01:30:00Z', 'Europe/Berlin', 'Sun, 25 Oct 2026, 02:30 UTC+1'];
        yield 'Berlin, spring: last minute before the gap' => ['2026-03-29T00:59:00Z', 'Europe/Berlin', 'Sun, 29 Mar 2026, 01:59 UTC+1'];
        yield 'Berlin, spring: 02:00 does not exist' => ['2026-03-29T01:00:00Z', 'Europe/Berlin', 'Sun, 29 Mar 2026, 03:00 UTC+2'];
        yield 'New York, autumn: first 01:30' => ['2026-11-01T05:30:00Z', 'America/New_York', 'Sun, 1 Nov 2026, 01:30 UTC' . self::MINUS . '4'];
        yield 'New York, autumn: second 01:30' => ['2026-11-01T06:30:00Z', 'America/New_York', 'Sun, 1 Nov 2026, 01:30 UTC' . self::MINUS . '5'];
        yield 'London, winter: zero offset reads UTC' => ['2026-12-01T12:00:00Z', 'Europe/London', 'Tue, 1 Dec 2026, 12:00 UTC'];
        yield 'London, summer' => ['2026-07-01T12:00:00Z', 'Europe/London', 'Wed, 1 Jul 2026, 13:00 UTC+1'];
    }

    #[DataProvider('daylightSavingSwitches')]
    public function testDaylightSavingSwitchesKeepEveryMomentDistinct(string $utc, string $zone, string $expected): void
    {
        self::assertSame($expected, $this->formatter->format(new DateTimeImmutable($utc), DateStyleEnum::FULL, $zone));
    }

    public function testNewYearsEveMovesTheYearTogetherWithTheDay(): void
    {
        $value = new DateTimeImmutable('2026-12-31T23:30:00Z');

        self::assertSame('31 Dec 2026', $this->formatter->format($value, DateStyleEnum::SHORT));
        self::assertSame('1 Jan 2027', $this->formatter->format($value, DateStyleEnum::SHORT, 'Europe/Berlin'));
        self::assertSame('Jan 2027', $this->formatter->format($value, DateStyleEnum::MONTH, 'Europe/Berlin'));
    }

    public function testTheZoneOfTheInputObjectDoesNotLeakIntoTheOutput(): void
    {
        // The same moment as lateSaturdayUtc(), created as Berlin wall-clock time.
        $berlin = new DateTimeImmutable('2026-09-27 01:30:00', new DateTimeZone('Europe/Berlin'));

        self::assertSame('Sat, 26 Sep 2026, 23:30 UTC', $this->formatter->format($berlin, DateStyleEnum::FULL));
        self::assertSame('2026-09-26T23:30:00+00:00', $this->formatter->isoUtc($berlin));
    }

    public function testThePhpDefaultTimezoneDoesNotMatter(): void
    {
        $this->useDefaultTimezone(self::FAR_FROM_UTC);

        self::assertSame('Sat, 26 Sep 2026, 23:30 UTC', $this->formatter->format($this->lateSaturdayUtc(), DateStyleEnum::FULL));
        self::assertSame('2026-09-26T23:30:00+00:00', $this->formatter->isoUtc($this->lateSaturdayUtc()));
    }

    /** @return iterable<string, array{string|null}> */
    public static function unusableZones(): iterable
    {
        yield 'no profile zone' => [null];
        yield 'empty' => [''];
        yield 'unknown name' => ['Mars/Olympus_Mons'];
    }

    #[DataProvider('unusableZones')]
    public function testUnusableZonesFallBackToLabelledUtc(?string $zone): void
    {
        self::assertSame(
            'Sat, 26 Sep 2026, 23:30 UTC',
            $this->formatter->format($this->lateSaturdayUtc(), DateStyleEnum::FULL, $zone),
        );
    }

    /**
     * A date with a clock comes as two parts, so a narrow column can break the
     * line between them and nowhere else (docs/design/daylight.md, "Dates day
     * first"). The order and the comma are decided here, in one place.
     *
     * @return iterable<string, array{DateStyleEnum, string|null, string, string}>
     */
    public static function clockStyles(): iterable
    {
        yield 'datetime' => [DateStyleEnum::DATETIME, null, 'Sat 26 Sep 2026,', '23:30 UTC'];
        yield 'full' => [DateStyleEnum::FULL, null, 'Sat, 26 Sep 2026,', '23:30 UTC'];
        yield 'full, in a zone with minutes' => [DateStyleEnum::FULL, 'Asia/Kolkata', 'Sun, 27 Sep 2026,', '05:00 UTC+5:30'];
    }

    #[DataProvider('clockStyles')]
    public function testADateWithAClockComesAsTheDateAndTheClockWithItsZone(DateStyleEnum $style, ?string $zone, string $date, string $clock): void
    {
        self::assertSame(
            [['kind' => DatePartEnum::DATE, 'text' => $date], ['kind' => DatePartEnum::CLOCK, 'text' => $clock]],
            $this->formatter->parts($this->lateSaturdayUtc(), $style, $zone),
        );
    }

    public function testADateWithoutAClockIsOnePart(): void
    {
        foreach ([DateStyleEnum::SHORT, DateStyleEnum::MONTH, DateStyleEnum::DAY, DateStyleEnum::AGO, DateStyleEnum::AGE] as $style) {
            $parts = $this->formatter->parts($this->lateSaturdayUtc(), $style);

            self::assertCount(1, $parts, $style->value);
            self::assertSame(DatePartEnum::DATE, $parts[0]['kind'], $style->value);
        }
    }

    /**
     * A mail gets the text, a page the parts: one date written twice. Both
     * are held to the same words, written out by hand, so neither can drift
     * from the other.
     *
     * @return iterable<string, array{DateStyleEnum, string}>
     */
    public static function writtenForKolkata(): iterable
    {
        yield 'full' => [DateStyleEnum::FULL, 'Sun, 27 Sep 2026, 05:00 UTC+5:30'];
        yield 'datetime' => [DateStyleEnum::DATETIME, 'Sun 27 Sep 2026, 05:00 UTC+5:30'];
        yield 'short' => [DateStyleEnum::SHORT, '27 Sep 2026'];
        yield 'month' => [DateStyleEnum::MONTH, 'Sep 2026'];
        yield 'day' => [DateStyleEnum::DAY, 'Sun 27 Sep 2026'];
    }

    #[DataProvider('writtenForKolkata')]
    public function testTheTextIsThePartsWithOneSpaceBetween(DateStyleEnum $style, string $expected): void
    {
        $parts = $this->formatter->parts($this->lateSaturdayUtc(), $style, 'Asia/Kolkata');

        self::assertSame($expected, implode(' ', array_column($parts, 'text')));
        self::assertSame($expected, $this->formatter->format($this->lateSaturdayUtc(), $style, 'Asia/Kolkata'));
    }

    public function testOnlyStylesWithAClockTimeCarryAZone(): void
    {
        foreach (DateStyleEnum::cases() as $style) {
            $text = $this->formatter->format($this->lateSaturdayUtc(), $style, 'Europe/Berlin');
            $hasClock = preg_match('/\d{2}:\d{2}/', $text) === 1;

            self::assertSame($style->hasTime(), $hasClock, $style->value);
            self::assertSame($hasClock, str_contains($text, 'UTC'), $style->value . ': ' . $text);
        }
    }

    /**
     * "Last seen" on the player list (design/daylight README "Players: last
     * seen, a time for everyone"): how long ago, by the UTC calendar on the
     * server; assets/lib/local_time.js writes the same by the viewer's.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function agoCases(): iterable
    {
        yield 'under a minute' => ['2026-09-29T11:59:40Z', 'just now'];
        yield 'a moment from a clock ahead' => ['2026-09-29T12:00:30Z', 'just now'];
        yield 'one minute' => ['2026-09-29T11:59:00Z', '1 min ago'];
        yield 'minutes' => ['2026-09-29T11:48:00Z', '12 min ago'];
        yield 'just under an hour' => ['2026-09-29T11:00:01Z', '59 min ago'];
        yield 'hours the same day' => ['2026-09-29T09:00:00Z', '3 h ago'];
        yield 'the day before' => ['2026-09-28T22:30:00Z', 'yesterday'];
        yield 'calendar days' => ['2026-09-26T20:00:00Z', '3 days ago'];
        yield 'a week' => ['2026-09-22T10:00:00Z', '7 days ago'];
        yield 'older: the day' => ['2026-09-21T10:00:00Z', '21 Sep 2026'];
    }

    #[DataProvider('agoCases')]
    public function testLastSeenSaysHowLongAgo(string $seen, string $expected): void
    {
        self::assertSame($expected, $this->formatter->ago(new DateTimeImmutable($seen), new DateTimeImmutable('2026-09-29T12:00:00Z')));
    }

    /**
     * The age beside a date (design/daylight README "Teams: the last match on
     * the Active tab"): as "last seen", but it stays an age after a week.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function ageCases(): iterable
    {
        yield 'hours the same day' => ['2026-09-29T09:00:00Z', '3 h ago'];
        yield 'the day before' => ['2026-09-28T22:30:00Z', 'yesterday'];
        yield 'a week' => ['2026-09-22T10:00:00Z', '7 days ago'];
        yield 'more than a week' => ['2026-09-21T10:00:00Z', '8 days ago'];
        yield 'the last days count' => ['2026-08-01T10:00:00Z', '59 days ago'];
        yield 'months' => ['2026-07-31T10:00:00Z', '2 months ago'];
        yield 'just under a year' => ['2025-09-30T10:00:00Z', '12 months ago'];
        yield 'a year' => ['2025-09-29T10:00:00Z', '1 year ago'];
        yield 'years' => ['2022-08-01T10:00:00Z', '4 years ago'];
        // Ahead, as when an invitation expires: the same steps with "in".
        yield 'minutes ahead' => ['2026-09-29T12:12:00Z', 'in 12 min'];
        yield 'hours ahead the same day' => ['2026-09-29T15:00:00Z', 'in 3 h'];
        yield 'the day after' => ['2026-09-30T08:00:00Z', 'tomorrow'];
        yield 'days ahead' => ['2026-10-04T10:00:00Z', 'in 5 days'];
        yield 'months ahead' => ['2026-12-01T10:00:00Z', 'in 2 months'];
    }

    #[DataProvider('ageCases')]
    public function testAnAgeStaysAnAgeAfterAWeek(string $date, string $expected): void
    {
        self::assertSame($expected, $this->formatter->age(new DateTimeImmutable($date), new DateTimeImmutable('2026-09-29T12:00:00Z')));
    }

    private function lateSaturdayUtc(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-09-26T23:30:00Z');
    }
}
