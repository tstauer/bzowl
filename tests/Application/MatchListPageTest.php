<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\MatchRepository;
use App\Service\MatchService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The match list is paginated: at most one page of matches per request
 * (newest first), a page navigation when there is more than one page, and
 * 404 for pages that do not exist (instead of an empty table).
 */
final class MatchListPageTest extends WebTestCase
{
    public function testFirstPageShowsExactlyOnePageOfMatches(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/matches');

        self::assertResponseIsSuccessful();
        $total = static::getContainer()->get(MatchRepository::class)->countListed();
        // Counts matches, not joined result rows: every match has two results.
        self::assertCount(min($total, MatchService::LIST_PAGE_SIZE), $crawler->filter('table tbody tr td[data-label="Date"]'));
        self::assertCount($total > MatchService::LIST_PAGE_SIZE ? 1 : 0, $crawler->filter('nav.pagination'));
    }

    public function testFixturesFillSeveralPages(): void
    {
        $total = static::getContainer()->get(MatchRepository::class)->countListed();

        // The demo history is league-sized, so pagination is always exercised.
        self::assertGreaterThan(2 * MatchService::LIST_PAGE_SIZE, $total);
    }

    public function testPaginationShowsPositionAndLinksToTheNextPage(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/matches');

        $nav = $crawler->filter('nav.pagination[aria-label="Match pages"]');
        self::assertCount(1, $nav);
        self::assertSame('1', $nav->filter('[aria-current="page"]')->text());
        self::assertStringStartsWith('1–' . MatchService::LIST_PAGE_SIZE . ' of ', $nav->filter('.pagination__status')->text());
        self::assertSame('/matches?page=2', $nav->filter('a[rel="next"]')->attr('href'));
        self::assertCount(0, $nav->filter('a[rel="prev"]'));
    }

    public function testPagesAreNewestFirstWithoutOverlap(): void
    {
        $client = static::createClient();

        $first = $this->listedMatches($client, 1);
        $second = $this->listedMatches($client, 2);

        self::assertSame([], array_intersect(array_keys($first), array_keys($second)));

        $timestamps = [...array_values($first), ...array_values($second)];
        $sorted = $timestamps;
        rsort($sorted);
        self::assertSame($sorted, $timestamps);
    }

    public function testLastPageIsReachable(): void
    {
        $client = static::createClient();
        $total = static::getContainer()->get(MatchRepository::class)->countListed();
        $lastPage = max(1, (int) ceil($total / MatchService::LIST_PAGE_SIZE));

        $crawler = $client->request('GET', '/matches?page=' . $lastPage);

        self::assertResponseIsSuccessful();
        $expectedRows = $total === 0 ? 0 : $total - ($lastPage - 1) * MatchService::LIST_PAGE_SIZE;
        self::assertCount($expectedRows, $crawler->filter('table tbody tr td[data-label="Date"]'));
        if ($lastPage > 1) {
            self::assertCount(0, $crawler->filter('nav.pagination a[rel="next"]'));
            self::assertSame((string) $lastPage, $crawler->filter('nav.pagination [aria-current="page"]')->text());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function provideMissingPages(): iterable
    {
        yield 'page zero' => ['0'];
        yield 'negative page' => ['-1'];
        yield 'far beyond the last page' => ['9999'];
        yield 'not a number' => ['abc'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideMissingPages')]
    public function testMissingPagesAnswerNotFound(string $page): void
    {
        $client = static::createClient();
        $client->request('GET', '/matches?page=' . $page);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array<string, string> match show URL => listed "Y-m-d H:i" timestamp, in list order
     */
    private function listedMatches(KernelBrowser $client, int $page): array
    {
        $crawler = $client->request('GET', '/matches?page=' . $page);
        self::assertResponseIsSuccessful();

        $matches = [];
        $crawler->filter('table tbody td[data-label="Date"] a')->each(
            static function ($link) use (&$matches): void {
                $matches[$link->attr('href')] = $link->text();
            },
        );

        return $matches;
    }
}
