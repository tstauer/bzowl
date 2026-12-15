<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Dto\PaginationViewData;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The shared contract of every paginated list page (App\Service\ListPaginator
 * + templates/components/pagination.html.twig): at most one page of items per
 * request, a page navigation when there is more than one page, and 404 for
 * pages that do not exist (instead of an empty list).
 *
 * Use it in a WebTestCase and describe the list with the hooks below; the
 * list's own behaviour (order, extra blocks) stays in the using test.
 */
trait PaginatedListPageTestTrait
{
    /** Path of the list, e.g. "/matches". */
    abstract protected static function listPath(): string;

    /** Accessible name of the page navigation, e.g. "Match pages". */
    abstract protected static function pagerLabel(): string;

    /** What the line beside the page links counts, e.g. "Matches". */
    abstract protected static function itemsName(): string;

    abstract protected static function perPage(): int;

    /** CSS selector matching exactly one element per listed item. */
    abstract protected static function itemSelector(): string;

    /** Number of items in the whole list, counted independently of the paginator. */
    abstract protected function expectedTotal(): int;

    public function testFirstPageShowsAtMostOnePageOfItems(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', static::listPath());

        self::assertResponseIsSuccessful();
        $this->assertListPage($crawler, new PaginationViewData(1, static::perPage(), $this->expectedTotal()));
    }

    public function testSecondPageContinuesTheList(): void
    {
        $client = static::createClient();
        $total = $this->expectedTotal();
        if ($total <= static::perPage()) {
            self::markTestSkipped('The list fits on one page.');
        }

        $crawler = $client->request('GET', static::listPath() . '?page=2');

        self::assertResponseIsSuccessful();
        $this->assertListPage($crawler, new PaginationViewData(2, static::perPage(), $total));
    }

    public function testLastPageIsReachable(): void
    {
        $client = static::createClient();
        $expected = new PaginationViewData(1, static::perPage(), $this->expectedTotal());
        $lastPage = new PaginationViewData($expected->pageCount(), static::perPage(), $expected->total);

        $crawler = $client->request('GET', static::listPath() . '?page=' . $lastPage->page);

        self::assertResponseIsSuccessful();
        $this->assertListPage($crawler, $lastPage);
    }

    /** @return iterable<string, array{string}> */
    public static function provideMissingPages(): iterable
    {
        yield 'page zero' => ['0'];
        yield 'negative page' => ['-1'];
        yield 'far beyond the last page' => ['9999'];
        yield 'not a number' => ['abc'];
    }

    #[DataProvider('provideMissingPages')]
    public function testMissingPagesAnswerNotFound(string $page): void
    {
        $client = static::createClient();
        $client->request('GET', static::listPath() . '?page=' . $page);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * The page shows exactly the expected slice of items, and the page
     * navigation (or its absence) matches the expected page arithmetic.
     */
    private function assertListPage(Crawler $crawler, PaginationViewData $expected): void
    {
        $itemsOnPage = $expected->total === 0 ? 0 : $expected->to() - $expected->from() + 1;
        self::assertCount($itemsOnPage, $crawler->filter(static::itemSelector()));

        $nav = $crawler->filter(sprintf('nav.pagination[aria-label="%s"]', static::pagerLabel()));
        if ($expected->pageCount() === 1) {
            self::assertCount(0, $nav, 'A single page has no page navigation.');

            return;
        }

        self::assertCount(1, $nav);
        self::assertSame((string) $expected->page, $nav->filter('[aria-current="page"]')->text());
        self::assertSame(
            // In words: a screen reader reads "1–20" as one number.
            sprintf('%s %d to %d of %d', static::itemsName(), $expected->from(), $expected->to(), $expected->total),
            $nav->filter('.pagination__status')->text(),
        );
        self::assertSame(
            $expected->hasPrevious() ? [static::listPath() . '?page=' . ($expected->page - 1)] : [],
            $nav->filter('a[rel="prev"]')->each(static fn(Crawler $link): ?string => $link->attr('href')),
        );
        self::assertSame(
            $expected->hasNext() ? [static::listPath() . '?page=' . ($expected->page + 1)] : [],
            $nav->filter('a[rel="next"]')->each(static fn(Crawler $link): ?string => $link->attr('href')),
        );
    }
}
