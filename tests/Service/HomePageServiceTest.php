<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\NewsEntity;
use App\Service\HomePageService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HomePageServiceTest extends TestCase
{
    private const string NOW = '2026-10-19 20:00:00';

    /**
     * @param list<string> $ages     age of each entry, newest first, as a relative date ("-3 days")
     * @param list<int>    $expected indexes of the kept entries
     */
    #[DataProvider('freshCases')]
    public function testKeepFreshKeepsTheNewestAndTheFreshOnesAfterIt(array $ages, array $expected): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $entries = array_map(static function (string $age) use ($now): NewsEntity {
            $news = new NewsEntity();
            $news->createdAt = $now->modify($age);

            return $news;
        }, $ages);

        $kept = HomePageService::keepFresh($entries, $now);

        self::assertSame(array_map(static fn (int $i): NewsEntity => $entries[$i], $expected), $kept);
    }

    public static function freshCases(): iterable
    {
        yield 'no entries' => [[], []];
        yield 'only one entry' => [['-90 days'], [0]];
        yield 'stale newest stays alone' => [['-40 days', '-41 days', '-42 days'], [0]];
        yield 'second fresh, third stale' => [['-1 day', '-3 days', '-20 days'], [0, 1]];
        yield 'all fresh' => [['-1 hour', '-2 days', '-13 days'], [0, 1, 2]];
        yield 'exactly 14 days is fresh' => [['-1 day', '-14 days'], [0, 1]];
        yield '14 days and a second is stale' => [['-1 day', '-14 days -1 second'], [0]];
        yield 'stops at the first stale one' => [['-1 day', '-20 days', '-2 days'], [0]];
    }

    #[DataProvider('headingCases')]
    public function testShiftHeadingsMovesHeadingsBelowTheEntryTitle(string $html, string $expected): void
    {
        self::assertSame($expected, HomePageService::shiftHeadings($html));
    }

    public static function headingCases(): iterable
    {
        yield 'no headings' => ['<p>Hello</p><ul><li>One</li></ul>', '<p>Hello</p><ul><li>One</li></ul>'];
        yield 'h1 becomes h4' => ['<h1>Rules</h1><p>Text</p>', '<h4>Rules</h4><p>Text</p>'];
        yield 'h2 becomes h5' => ['<h2 id="a">Part</h2>', '<h5 id="a">Part</h5>'];
        yield 'deep headings stop at h6' => ['<h3>A</h3><h6>B</h6>', '<h6>A</h6><h6>B</h6>'];
        yield 'other tags starting with h stay' => ['<hr><p>x</p>', '<hr><p>x</p>'];
        yield 'escaped text stays' => ['<p>&lt;h1&gt;</p>', '<p>&lt;h1&gt;</p>'];
    }
}
