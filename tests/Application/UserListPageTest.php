<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use App\Service\UserService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The player list is paginated; the shared pagination contract comes from
 * PaginatedListPageTestTrait. "Online now" heads the first page only.
 */
final class UserListPageTest extends WebTestCase
{
    use PaginatedListPageTestTrait;

    protected static function listPath(): string
    {
        return '/users';
    }

    protected static function pagerLabel(): string
    {
        return 'Player pages';
    }

    protected static function perPage(): int
    {
        return UserService::LIST_PAGE_SIZE;
    }

    protected static function itemSelector(): string
    {
        return 'table tbody tr th.col-player';
    }

    protected function expectedTotal(): int
    {
        return static::getContainer()->get(UserRepository::class)->countActive();
    }

    public function testEveryListedPlayerShowsTheActivityOfTheLast45Days(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/users');

        self::assertSelectorTextContains('table thead', 'Activity');
        $this->assertCount(
            $crawler->filter('table tbody tr th.col-player')->count(),
            $crawler->filter('table tbody tr td.col-activity'),
        );
    }

    /**
     * The Country column: the flag and the country's name, as in the roster;
     * on phones the line under the player names it after the team (design/daylight
     * README "Players: the country with its flag").
     */
    public function testTheCountryShowsWithItsFlagAndName(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/users');

        self::assertContains('Country', $crawler->filter('table thead th')->each(static fn ($th): string => trim($th->text())));
        $withCountry = $crawler->filter('table tbody tr')->reduce(static fn ($tr): bool => $tr->filter('td.col-country img.country-flag')->count() === 1);
        self::assertGreaterThan(0, $withCountry->count(), 'Fixture: some listed player has a country.');
        $row = $withCountry->first();
        $name = trim($row->filter('td.col-country')->text());
        self::assertNotSame('', $name, 'the country in words beside the flag');
        self::assertSame('', $row->filter('td.col-country img')->attr('alt'), 'the name stands beside the flag');
        self::assertStringEndsWith(' · ' . $name, trim($row->filter('th.col-player .row-meta')->text()));
        self::assertCount(0, $crawler->filter('th.col-player img.country-flag'), 'no flag after the name any more');
    }

    /**
     * The last column, "Last seen": when the player last had the site open
     * (the presence heartbeat), else their last login, as a time the browser
     * counts from now (design/daylight README "Players: last seen, a time
     * for everyone").
     */
    public function testLastSeenIsTheLastColumnAndCountsFromTheHeartbeat(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $users = $container->get(UserRepository::class);
        $referee = $users->findOneBy(['username' => 'referee1']);
        $seen = new DateTimeImmutable('-3 hours');
        $container->get(UserPresenceRepository::class)->touch($referee, $seen);

        $crawler = $client->request('GET', '/users');

        self::assertSame('Last seen', trim($crawler->filter('table thead th')->last()->text()));
        $row = $crawler->filter(sprintf('table tbody tr:has(a[href="/users/%d/show"])', $referee->id));
        $time = $row->filter('td.col-seen time');
        self::assertCount(1, $time);
        self::assertSame('ago', $time->attr('data-when-style-value'));
        // The test database keeps earlier heartbeats and logins: the latest of them counts.
        $presence = $container->get(UserPresenceRepository::class)->lastSeenByUser([$referee->id])[$referee->id];
        $latest = max($presence, $referee->lastLoginAt ?? $presence);
        self::assertGreaterThanOrEqual($seen, $latest);
        self::assertSame($latest->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s+00:00'), $time->attr('datetime'));
        self::assertMatchesRegularExpression('/^(just now|\d+ min ago|\d+ h ago|yesterday)$/', trim($time->text()), 'the server writes it too');
        self::assertCount(0, $crawler->filter('table thead th:contains("Last Login")'));
    }

    /**
     * A player without a team: "no team" in the grey of an empty value, not a
     * link; "No team · country" under the name on phones (design/daylight
     * README "Players: a player without a team").
     */
    public function testAPlayerWithoutATeamReadsNoTeamInGrey(): void
    {
        $client = static::createClient();
        $users = static::getContainer()->get(UserRepository::class);
        $referee = $users->findOneBy(['username' => 'referee1']);
        self::assertNull($referee->team, 'Fixture: referee1 has no team.');

        $crawler = $client->request('GET', '/users');

        $row = $crawler->filter(sprintf('table tbody tr:has(a[href="/users/%d/show"])', $referee->id));
        $team = $row->filter('td.col-wide')->first();
        self::assertSame('no team', trim($team->filter('span.no-value')->text()));
        self::assertCount(0, $team->filter('a'));
        self::assertStringStartsWith('No team', trim($row->filter('.row-meta')->text()));
        self::assertStringNotContainsString('(teamless)', $crawler->filter('table')->text());
    }

    public function testOnlineNowListsRecentPlayersOnTheFirstPageOnly(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $users = $container->get(UserRepository::class);
        $presence = $container->get(UserPresenceRepository::class);
        // referee: heartbeat just now; teamleader: an hour ago, outside the window.
        $presence->touch($users->findOneBy(['username' => 'referee1']), new DateTimeImmutable());
        $presence->touch($users->findOneBy(['username' => 'teamleader1']), new DateTimeImmutable('-1 hour'));

        $crawler = $client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        $block = $crawler->filter('section.online-players');
        self::assertCount(1, $block);
        $names = $block->filter('.online-player__name')->each(static fn($node): string => $node->text());
        self::assertContains('referee1', $names);
        self::assertNotContains('teamleader1', $names);

        if ($users->countActive() > UserService::LIST_PAGE_SIZE) {
            $crawler = $client->request('GET', '/users?page=2');
            self::assertCount(0, $crawler->filter('section.online-players'));
        }
    }
}
