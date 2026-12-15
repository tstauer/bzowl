<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Controller\NewsController;
use App\Repository\NewsRepository;
use App\Story\DemoDataStory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The news list is paginated (newest first, entries in full); the shared
 * pagination contract comes from PaginatedListPageTestTrait.
 */
final class NewsListPageTest extends WebTestCase
{
    use PaginatedListPageTestTrait;

    protected static function listPath(): string
    {
        return '/news';
    }

    protected static function itemsName(): string
    {
        return 'News';
    }

    protected static function pagerLabel(): string
    {
        return 'News pages';
    }

    protected static function perPage(): int
    {
        return NewsController::LIST_PAGE_SIZE;
    }

    protected static function itemSelector(): string
    {
        return 'article.news-entry .news-entry__title a[href^="/news/"]';
    }

    protected function expectedTotal(): int
    {
        return static::getContainer()->get(NewsRepository::class)->count(['page' => 'news']);
    }

    public function testFixturesFillSeveralPages(): void
    {
        static::bootKernel();

        self::assertGreaterThanOrEqual(DemoDataStory::NEWS_COUNT, $this->expectedTotal());
        self::assertGreaterThan(2 * NewsController::LIST_PAGE_SIZE, $this->expectedTotal());
    }

    public function testPagesAreNewestFirst(): void
    {
        $client = static::createClient();

        $dates = [];
        foreach ([1, 2] as $page) {
            $crawler = $client->request('GET', '/news?page=' . $page);
            self::assertResponseIsSuccessful();
            $crawler->filter('article.news-entry .news-entry__meta')->each(
                static function (Crawler $meta) use (&$dates): void {
                    // The day is enough to read; the <time> keeps the instant in UTC.
                    self::assertMatchesRegularExpression('/^\d{1,2} \w{3} \d{4} · by \S/', trim($meta->text()));
                    // All in UTC with the same offset, so string order is time order.
                    $dates[] = $meta->filter('time')->attr('datetime');
                },
            );
        }

        $sorted = $dates;
        rsort($sorted);
        self::assertSame($sorted, $dates);
    }
}
