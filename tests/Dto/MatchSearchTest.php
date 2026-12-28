<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\MatchSearch;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the match list is searched for (design/daylight README "Matches: the search"). */
final class MatchSearchTest extends TestCase
{
    public function testWithoutAnythingAskedItIsTheWholeList(): void
    {
        $search = new MatchSearch();

        self::assertFalse($search->isActive());
        self::assertSame([], $search->parameters());
        self::assertSame([null, null], $search->period(new DateTimeImmutable('2026-12-15 10:00 UTC')));
    }

    public function testAPartOfATeamsNameFindsItWhateverTheCaseAndTheAccents(): void
    {
        $search = new MatchSearch('  LOKKE ', 'labedz');

        self::assertTrue($search->isActive());
        self::assertTrue($search->teamMatches('Løkke Lions'));
        self::assertFalse($search->teamMatches('Łabędź'));
        self::assertTrue($search->againstMatches('Łabędź'));
        self::assertSame(['team' => 'LOKKE', 'against' => 'labedz'], $search->parameters());
    }

    public function testASecondTeamAloneIsTheTeam(): void
    {
        $search = new MatchSearch('', 'leffler');

        self::assertSame(['leffler', ''], [$search->team, $search->against]);
    }

    /** @return iterable<string, array{string, string, string|null, string|null}> */
    public static function periods(): iterable
    {
        yield 'any time' => ['', '', null, null];
        yield 'the last twelve months' => ['last-12-months', 'last-12-months', '2025-12-15 10:00', null];
        yield 'a year' => ['2013', '2013', '2013-01-01 00:00', '2014-01-01 00:00'];
        yield 'a month, as the old website wrote it' => ['2013-01', '2013-01', '2013-01-01 00:00', '2013-02-01 00:00'];
        yield 'December ends with the year' => ['2026-12', '2026-12', '2026-12-01 00:00', '2027-01-01 00:00'];
        yield 'a season' => ['fall-2026', 'fall-2026', '2026-10-01 00:00', '2027-01-01 00:00'];
        yield 'a season ends where the next one starts' => ['winter-2026', 'winter-2026', '2026-01-01 00:00', '2026-04-01 00:00'];
        yield 'no fifth season' => ['autumn-2026', '', null, null];
        yield 'a line break is no part of a season' => ["fall-2026\n", '', null, null];
        yield 'no season without an end' => ['fall-9999', '', null, null];
        yield 'no thirteenth month' => ['2013-13', '', null, null];
        yield 'no day' => ['2013-01-05', '', null, null];
        yield 'not a time' => ['soon', '', null, null];
    }

    #[DataProvider('periods')]
    public function testWhenIsAnyTimeTheLastTwelveMonthsAYearOrAMonthInUtc(string $when, string $kept, ?string $from, ?string $until): void
    {
        $search = new MatchSearch(when: $when);
        $utc = static fn(?string $time): ?DateTimeImmutable => $time === null ? null : new DateTimeImmutable($time . ' UTC');

        self::assertSame($kept, $search->when);
        self::assertEquals([$utc($from), $utc($until)], $search->period(new DateTimeImmutable('2026-12-15 11:00', new \DateTimeZone('Europe/Berlin'))));
        self::assertSame($kept !== '', $search->isActive());
    }

    public function testAYearAndAMonthSayWhichTheyAre(): void
    {
        self::assertSame([2013, null], [(new MatchSearch(when: '2013'))->year(), (new MatchSearch(when: '2013'))->month()?->format('Y-m')]);
        self::assertSame([null, '2013-01'], [(new MatchSearch(when: '2013-01'))->year(), (new MatchSearch(when: '2013-01'))->month()?->format('Y-m')]);
        self::assertSame([null, null], [(new MatchSearch(when: 'last-12-months'))->year(), (new MatchSearch(when: 'last-12-months'))->month()]);
    }

    public function testAMapAloneIsASearch(): void
    {
        $search = new MatchSearch(map: ' HiX ');

        self::assertTrue($search->isActive());
        self::assertSame('HiX', $search->map);
        self::assertSame(['map' => 'HiX'], $search->parameters());
    }

    public function testAMapCalledZeroIsAMap(): void
    {
        $search = new MatchSearch(map: '0');

        self::assertTrue($search->isActive());
        self::assertSame(['map' => '0'], $search->parameters());
    }

    public function testLinksKeepEveryPart(): void
    {
        self::assertSame(
            ['team' => 'treu', 'against' => 'leff', 'map' => 'hix', 'when' => 'fall-2026'],
            (new MatchSearch('treu', 'leff', 'fall-2026', 'hix'))->parameters(),
        );
    }

    public function testASeasonIsNoYear(): void
    {
        $search = new MatchSearch(when: 'fall-2026');

        self::assertSame('fall-2026', $search->season()?->slug());
        self::assertSame([null, null, []], [$search->year(), $search->month(), $search->months(new DateTimeImmutable())]);
        self::assertNull((new MatchSearch(when: '2026'))->season());
    }

    public function testAMonthHasItsName(): void
    {
        self::assertSame('January 2013', (new MatchSearch(when: '2013-01'))->monthName());
        self::assertNull((new MatchSearch(when: '2013'))->monthName());
    }

    public function testAYearLeadsToItsMonthsUpToThisOne(): void
    {
        $now = new DateTimeImmutable('2026-03-31 23:30', new \DateTimeZone('UTC'));

        $past = (new MatchSearch('treu', when: '2025'))->months($now);
        self::assertCount(12, $past);
        self::assertSame(['when' => '2025-01', 'short' => 'Jan', 'name' => 'January 2025'], $past[0]);
        self::assertSame(['when' => '2025-12', 'short' => 'Dec', 'name' => 'December 2025'], $past[11]);

        self::assertSame(['Jan', 'Feb', 'Mar'], array_column((new MatchSearch(when: '2026'))->months($now), 'short'));
        self::assertSame([], (new MatchSearch(when: '2026-03'))->months($now));
        self::assertSame([], (new MatchSearch())->months($now));
    }

    public function testTextThatIsNoTextIsIgnored(): void
    {
        self::assertFalse((new MatchSearch("\xC3\x28", "\xFF", map: "\xFF"))->isActive());
    }
}
