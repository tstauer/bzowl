<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\NewsEntity;
use App\Repository\MatchRepository;
use App\Repository\NewsRepository;
use App\Service\HomePageService;
use App\Story\DemoDataStory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The home page: a short welcome, then the news (the newest entry in full,
 * plus the next ones while they are at most 14 days old), "Your team" for
 * signed-in players, and "Latest results".
 */
final class HomePageTest extends WebTestCase
{
    use ClockSensitiveTrait;

    public function testVisitorSeesShortWelcomeInsteadOfHero(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1.home-intro__title', 'Welcome to BZOWL');
        self::assertCount(0, $crawler->filter('.home-hero'));
        self::assertSame('/teams', $crawler->filter('.home-intro__actions a')->attr('href'));
    }

    public function testNewestEntryComesFirstWithItsFormatting(): void
    {
        $newest = $this->newestNews();
        static::mockTime($newest[0]->createdAt->modify('+1 day'));
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $first = $crawler->filter('.news-feed .news-entry')->first();
        self::assertSame('/news/' . $newest[0]->id, $first->filter('.news-entry__title a')->attr('href'));
        // The fixture entry "New season starting soon": a paragraph and a list.
        self::assertSame('New season starting soon', trim($first->filter('.news-entry__title')->text()));
        self::assertSame('The new season starts next week.', trim($first->filter('.news-entry__text.user-content > p')->text()));
        self::assertSame(
            ['Register your team', 'Schedule your matches'],
            $first->filter('.news-entry__text.user-content ul li')->each(static fn (Crawler $li): string => trim($li->text())),
        );
        self::assertSame('short', $first->filter('.news-entry__meta time')->attr('data-when-style-value'));
    }

    public function testFreshEntriesFollowTheNewestUpToThree(): void
    {
        $newest = $this->newestNews();
        // The third newest fixture entry is about a week older than the newest.
        static::mockTime($newest[0]->createdAt->modify('+1 day'));
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertSame(
            array_map(static fn (NewsEntity $news): string => '/news/' . $news->id, $newest),
            $crawler->filter('.news-feed .news-entry__title a')->each(static fn (Crawler $link): ?string => $link->attr('href')),
        );
    }

    public function testStaleEntriesAreHiddenButCounted(): void
    {
        $newest = $this->newestNews();
        // Every entry after the newest is now older than 14 days.
        static::mockTime($newest[1]->createdAt->modify(sprintf('+%d days +1 hour', HomePageService::NEWS_FRESH_DAYS)));
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $links = $crawler->filter('.news-feed .news-entry__title a');
        self::assertCount(1, $links);
        self::assertSame('/news/' . $newest[0]->id, $links->attr('href'));

        $total = static::getContainer()->get(NewsRepository::class)->count(['page' => HomePageService::NEWS_PAGE]);
        self::assertSame(sprintf('All %d news', $total), trim($crawler->filter('.news-strip .section-head__more')->text()));
    }

    public function testBeforeTheFirstNewsTheStripSaysSo(): void
    {
        $client = static::createClient();
        // One kernel, so the rolled-back transaction keeps the entries for other tests.
        $client->disableReboot();
        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $entityManager->beginTransaction();
        try {
            $entityManager->createQuery('DELETE FROM ' . NewsEntity::class . ' n')->execute();
            $strip = $client->request('GET', '/')->filter('.news-strip');

            self::assertSame('News', trim($strip->filter('h2')->text()));
            self::assertSame('All news', trim($strip->filter('.section-head__more')->text()));
            self::assertSame('No news yet.', trim($strip->filter('.section-lede')->text()));
            self::assertCount(0, $strip->filter('.news-feed'));
        } finally {
            $entityManager->rollback();
        }
    }

    public function testEntryWithoutTextShowsOnlyTitleAndMeta(): void
    {
        $newestAt = $this->newestNews()[0]->createdAt;
        $client = static::createClient();
        // One kernel, so the rolled-back transaction keeps the entry away from other tests.
        $client->disableReboot();
        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $entityManager->beginTransaction();
        try {
            $news = new NewsEntity();
            $news->title = 'Only a title';
            $news->createdAt = $newestAt->modify('+1 minute');
            $entityManager->persist($news);
            $entityManager->flush();
            static::mockTime($news->createdAt->modify('+1 minute'));

            $crawler = $client->request('GET', '/');

            $first = $crawler->filter('.news-feed .news-entry')->first();
            self::assertSame('Only a title', trim($first->filter('.news-entry__title')->text()));
            self::assertCount(1, $first->filter('.news-entry__meta'));
            self::assertCount(0, $first->filter('.news-entry__text'));
        } finally {
            $entityManager->rollback();
        }
    }

    public function testAllNewsLinkCountsEveryEntry(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $total = static::getContainer()->get(NewsRepository::class)->count(['page' => HomePageService::NEWS_PAGE]);
        $link = $crawler->filter('.news-strip .section-head__more');
        self::assertSame(sprintf('All %d news', $total), trim($link->text()));
        self::assertSame('/news', $link->attr('href'));
    }

    public function testLatestResultsListTheFourNewestEntries(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $newest = static::getContainer()->get(MatchRepository::class)->findBy([], ['id' => 'DESC'], 4);
        $expected = array_map(static fn ($match): string => '/matches/' . $match->id . '/show', $newest);

        $section = $crawler->filter('.home-results');
        self::assertSame('Latest results', trim($section->filter('h2')->text()));
        self::assertSame('/matches', $section->filter('.section-head__more')->attr('href'));
        $links = $section->filter('.match-table__date-row a')->each(
            static fn (Crawler $link): ?string => $link->attr('href'),
        );
        self::assertSame($expected, $links);

        // The date row names the match; every team row carries its team id.
        self::assertSame('Match #' . $newest[0]->id, trim($section->filter('.match-table__date-row a')->first()->text()));
        self::assertGreaterThanOrEqual(8, $section->filter('tr[data-team-id]')->count());
    }

    public function testLateEntryShowsOnTopWithItsNote(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $first = $crawler->filter('.home-results .match-table tbody')->first();
        self::assertStringContainsString('Captain Team', $first->text());
        self::assertSame(
            sprintf('Entered %d days after the match', DemoDataStory::LATE_ENTRY_DAYS),
            trim($first->filter('.match-table__note--late')->text()),
        );
        // Matches entered in time carry no note.
        self::assertCount(1, $crawler->filter('.home-results .match-table__note--late'));
    }

    public function testVisitorGetsNoYourTeamFrame(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertCount(0, $crawler->filter('turbo-frame#home-your-team'));
        self::assertCount(0, $crawler->filter('.home-cols--two'));
    }

    public function testPlayerGetsTheLazyYourTeamFrameWithItsStates(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login/test/captain1');
        self::assertResponseRedirects('/');
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $frame = $crawler->filter('turbo-frame#home-your-team');
        self::assertCount(1, $frame);
        self::assertSame('/home/your-team', $frame->attr('src'));
        self::assertSame('lazy', $frame->attr('loading'));
        self::assertSame('_top', $frame->attr('target'));
        // "Loading…" shows only while the frame loads; without JavaScript the <noscript> note shows.
        self::assertCount(1, $frame->filter('.live-loading .loading-line'));
        self::assertCount(1, $frame->filter('noscript'));

        // The states themselves: LazyPartStatesTest.
        $section = $crawler->filter('.home-your-team');
        self::assertStringContainsString('live-frame', (string) $section->attr('data-controller'));
        self::assertCount(1, $section->filter('template[data-live-frame-target="error"]'));
        self::assertCount(1, $crawler->filter('.home-cols--two[data-controller="your-team"]'));
    }

    public function testMatchListKeepsKickoffOrderWithoutTheLateNote(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/matches');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.match-table__note--late'));
        self::assertStringNotContainsString('Captain Team', $crawler->filter('.match-table tbody')->first()->text());
    }

    /** @return list<NewsEntity> the three newest entries of the news page, in home page order */
    private function newestNews(): array
    {
        static::bootKernel();
        $newest = static::getContainer()->get(NewsRepository::class)
            ->findBy(['page' => HomePageService::NEWS_PAGE], ['createdAt' => 'DESC', 'id' => 'DESC'], 3);
        static::ensureKernelShutdown();

        return $newest;
    }
}
