<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\PaginationViewData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaginationViewDataTest extends TestCase
{
    public function testMiddlePageArithmetic(): void
    {
        $pagination = new PaginationViewData(page: 2, perPage: 50, total: 120);

        self::assertSame(3, $pagination->pageCount());
        self::assertSame(50, $pagination->offset());
        self::assertSame(51, $pagination->from());
        self::assertSame(100, $pagination->to());
        self::assertTrue($pagination->hasPrevious());
        self::assertTrue($pagination->hasNext());
        self::assertFalse($pagination->isOutOfRange());
    }

    public function testLastPageIsPartial(): void
    {
        $pagination = new PaginationViewData(page: 3, perPage: 50, total: 120);

        self::assertSame(101, $pagination->from());
        self::assertSame(120, $pagination->to());
        self::assertFalse($pagination->hasNext());
    }

    public function testEmptyListStillHasPageOne(): void
    {
        $pagination = new PaginationViewData(page: 1, perPage: 50, total: 0);

        self::assertSame(1, $pagination->pageCount());
        self::assertFalse($pagination->isOutOfRange());
        self::assertSame(0, $pagination->from());
        self::assertSame(0, $pagination->to());
        self::assertSame([1], $pagination->pages());
    }

    /** @return iterable<string, array{int}> */
    public static function provideOutOfRangePages(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-3];
        yield 'beyond the last page' => [4];
    }

    #[DataProvider('provideOutOfRangePages')]
    public function testPagesOutsideTheListAreOutOfRange(int $page): void
    {
        self::assertTrue((new PaginationViewData($page, 50, 120))->isOutOfRange());
    }

    /** @return iterable<string, array{int, int, list<int|null>}> */
    public static function providePageWindows(): iterable
    {
        yield 'few pages: no gaps' => [2, 3, [1, 2, 3]];
        yield 'first page' => [1, 7, [1, 2, null, 7]];
        yield 'middle page' => [5, 9, [1, null, 4, 5, 6, null, 9]];
        yield 'a single missing page is shown, not elided' => [4, 9, [1, 2, 3, 4, 5, null, 9]];
        yield 'last page' => [7, 7, [1, null, 6, 7]];
    }

    /** @param list<int|null> $expected */
    #[DataProvider('providePageWindows')]
    public function testPagesShowFirstLastAndNeighbours(int $page, int $pageCount, array $expected): void
    {
        $pagination = new PaginationViewData($page, 10, $pageCount * 10);

        self::assertSame($expected, $pagination->pages());
    }

    /** @return iterable<string, array{int, int, list<int|null>}> */
    public static function providePhoneWindows(): iterable
    {
        yield 'middle page' => [5, 11, [1, null, 5, null, 11]];
        yield 'first page' => [1, 11, [1, null, 11]];
        yield 'a single missing page is shown, not elided' => [3, 11, [1, 2, 3, null, 11]];
        yield 'two pages' => [2, 2, [1, 2]];
    }

    /**
     * Phones: the first, the current and the last page (GOV.UK's pattern,
     * design/daylight README "Page links").
     *
     * @param list<int|null> $expected
     */
    #[DataProvider('providePhoneWindows')]
    public function testPhonesShowFirstCurrentAndLast(int $page, int $pageCount, array $expected): void
    {
        self::assertSame($expected, (new PaginationViewData($page, 10, $pageCount * 10))->pages(0));
    }
}
