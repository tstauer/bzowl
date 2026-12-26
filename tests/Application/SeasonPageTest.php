<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Service\Season;
use App\Service\SeasonService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Seasons follow the calendar quarters, so the pages are read against the
 * season the demo history falls into today, never against fixed dates.
 */
final class SeasonPageTest extends WebTestCase
{
    public function testTheSeasonsPageShowsTheRunningSeasonToAnonymousVisitors(): void
    {
        $client = static::createClient();
        $current = Season::containing(new DateTimeImmutable());

        $crawler = $client->request('GET', '/seasons');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $this->title($current));
        self::assertSelectorTextContains('.season-header', 'Running');
        self::assertSelectorTextContains('.season-rules', 'Win 4 · Draw 2 · Loss 1 · official matches between league teams count');
        // On the first day of a quarter the demo history may not have reached the new season yet.
        $this->assertCount(1, $crawler->filter('.season-standings'));
    }

    public function testStandingsListEveryTeamWithAnOfficialMatchOfTheSeason(): void
    {
        $client = static::createClient();
        $current = Season::containing(new DateTimeImmutable());
        $expected = static::getContainer()->get(SeasonService::class)->getViewData($current, new DateTimeImmutable());

        $crawler = $client->request('GET', '/seasons');

        $this->assertCount($expected->activeTeams(), $crawler->filter('table.standings tbody tr'));
        $this->assertCount($expected->activePlayers(), $crawler->filter('table.leaderboard tbody tr'));
        self::assertSelectorTextContains('.season-leaderboard', 'Only players recorded in a match count');
    }

    public function testAPastSeasonHasItsOwnPageWithNavigationBothWays(): void
    {
        $client = static::createClient();
        $current = Season::containing(new DateTimeImmutable());
        $previous = $current->previous();

        $crawler = $client->request('GET', '/seasons/' . $previous->slug());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $this->title($previous));
        self::assertSelectorTextContains('.season-header', 'Ended');
        $this->assertCount(1, $crawler->filter(sprintf('.season-pager a[href="/seasons/%s"]', $current->slug())));
    }

    public function testTheSeasonsPageListsPastSeasons(): void
    {
        $client = static::createClient();
        $previous = Season::containing(new DateTimeImmutable())->previous();

        $crawler = $client->request('GET', '/seasons');

        $this->assertCount(1, $crawler->filter(sprintf('.past-seasons a[href="/seasons/%s"]', $previous->slug())));
    }

    #[DataProvider('provideUnknownSeasons')]
    public function testSeasonsTheLeagueDoesNotHaveAreNotFound(string $slug): void
    {
        $client = static::createClient();

        $client->request('GET', '/seasons/' . $slug);

        self::assertResponseStatusCodeSame(404);
    }

    public static function provideUnknownSeasons(): iterable
    {
        yield 'next season' => [Season::containing(new DateTimeImmutable())->next()->slug()];
        yield 'before the first match' => ['winter-2000'];
        yield 'unknown period' => ['autumn-2026'];
        yield 'upper case' => ['Summer-2026'];
    }

    public function testTheMainMenuLinksToTheSeasons(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/news');

        $link = $crawler->filter('nav.nav a[href="/seasons"]');
        $this->assertCount(1, $link);
        $this->assertSame('Seasons', trim($link->text()));
    }

    /**
     * Logged-in players hold the permissions of their groups, not those of
     * anonymous visitors, so they need the season permission of their own.
     */
    public function testALoggedInPlayerSeesTheSeasonsToo(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login/test/player1');

        $crawler = $client->request('GET', '/seasons');

        self::assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('nav.nav a[href="/seasons"]'));
    }

    private function title(Season $season): string
    {
        return ucfirst($season->period->value) . ' ' . $season->year;
    }
}
