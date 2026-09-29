<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\MatchRepository;
use App\Service\MatchService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The match list is paginated (newest first); the shared pagination contract
 * comes from PaginatedListPageTestTrait.
 */
final class MatchListPageTest extends WebTestCase
{
    use PaginatedListPageTestTrait;

    protected static function listPath(): string
    {
        return '/matches';
    }

    protected static function pagerLabel(): string
    {
        return 'Match pages';
    }

    protected static function perPage(): int
    {
        return MatchService::LIST_PAGE_SIZE;
    }

    protected static function itemSelector(): string
    {
        return 'table tbody tr td[data-label="Date"]';
    }

    protected function expectedTotal(): int
    {
        // Every fixture match has results, so all of them are listed.
        return static::getContainer()->get(MatchRepository::class)->count([]);
    }

    public function testFixturesFillSeveralPages(): void
    {
        static::bootKernel();

        // The demo history is league-sized, so pagination is always exercised.
        self::assertGreaterThan(2 * MatchService::LIST_PAGE_SIZE, $this->expectedTotal());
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

    /**
     * @return array<string, string> match show URL => the listed moment (UTC, ISO 8601), in list order
     */
    private function listedMatches(KernelBrowser $client, int $page): array
    {
        $crawler = $client->request('GET', '/matches?page=' . $page);
        self::assertResponseIsSuccessful();

        $matches = [];
        $crawler->filter('table tbody td[data-label="Date"] a')->each(
            static function ($link) use (&$matches): void {
                // All in UTC with the same offset, so string order is time order.
                $matches[$link->attr('href')] = $link->filter('time')->attr('datetime');
            },
        );

        return $matches;
    }
}
