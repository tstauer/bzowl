<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\MatchParticipationRepository;
use App\Repository\UserPresenceRepository;
use App\Service\EloCalculator;
use App\Repository\UserRepository;
use App\Service\UserService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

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

    protected static function itemsName(): string
    {
        return 'Players';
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
        // Whole seconds, as the database keeps them.
        $seen = new DateTimeImmutable('@' . (time() - 3 * 3600));
        $container->get(UserPresenceRepository::class)->touch($referee, $seen);

        $crawler = $client->request('GET', '/users');

        self::assertStringStartsWith('Last seen', trim($crawler->filter('table thead th')->last()->text()));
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

    public function testAPlayerWhoWasNeverSeenReadsNeverInGrey(): void
    {
        $never = static::createClient()->request('GET', '/users')->filter('td.col-seen:not(:has(time))');

        self::assertGreaterThan(0, $never->count(), 'Fixture: somebody never logged in.');
        self::assertSame(['Never'], array_unique($never->each(static fn (Crawler $cell): string => $cell->filter('.no-value')->text(''))));
    }

    /**
     * The Rating column after Country, wide screens only: the rank image and
     * the number, as the roster shows it (design/daylight README "Players:
     * the rating").
     */
    public function testTheRatingFollowsTheCountryOnWideScreens(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        $crawler = $client->request('GET', '/users');

        $heads = $crawler->filter('table thead th')->each(static fn ($th): string => trim($th->text()));
        self::assertSame('Rating', $heads[array_search('Country', $heads, true) + 1]);
        self::assertStringContainsString('col-wide', (string) $crawler->filter('table thead th')->eq(array_search('Rating', $heads, true))->attr('class'));

        $ratings = $container->get(MatchParticipationRepository::class);
        $start = $container->get(EloCalculator::class)->getDefaultRating();
        $crawler->filter('table tbody tr')->each(function ($row) use ($ratings, $start): void {
            $id = (int) preg_replace('#^/users/(\d+)/show$#', '$1', (string) $row->filter('th.col-player a')->attr('href'));
            $expected = $ratings->findLatestRatingForUser($id) ?? $start;
            self::assertSame((string) $expected, trim($row->filter('td.col-rating .rating__num')->text()));
        });
    }

    /**
     * The own row (design/daylight README "Players: the own row"): the server
     * writes the same table for every viewer, each row with its player's id;
     * the browser marks the row of the viewer named by the account menu
     * (own_row_controller.js, tests/e2e/user_list.spec.ts).
     */
    public function testTheTableIsTheSameForEveryViewerAndTheAccountNamesTheViewer(): void
    {
        $client = static::createClient();
        $users = static::getContainer()->get(UserRepository::class);
        $tables = [];
        foreach (['teamleader1', 'player1'] as $name) {
            $viewer = $users->findOneBy(['username' => $name]);
            $client->loginUser($viewer);
            // The search finds both; the first page of all players may show neither.
            $crawler = $client->request('GET', '/users?q=er1');

            self::assertSame((string) $viewer->id, $crawler->filter('.account[data-viewer-id]')->attr('data-viewer-id'));
            $table = $crawler->filter('table.table--striped');
            self::assertSame('own-row', $table->attr('data-controller'));
            self::assertCount(0, $table->filter('tr.is-you, .your-team-label'));
            $row = $table->filter(sprintf('tbody tr[data-user-id="%d"]', $viewer->id));
            self::assertCount(1, $row);
            self::assertSame((string) $viewer->id, $row->attr('data-user-id'));
            // The browser's "Last seen" aside, the rows carry nothing of the viewer.
            $tables[] = preg_replace('/<td class="col-seen">.*?<\/td>/s', '', $table->html());
        }
        self::assertSame($tables[0], $tables[1]);
    }

    /**
     * "Online now" loads after the page (design/daylight README "Online now:
     * while it loads"): the page carries the heading and the loading line,
     * the same for everybody; the list comes from its own fragment.
     */
    public function testOnlineNowLoadsAfterThePageOnTheFirstPageOnly(): void
    {
        $client = static::createClient();
        $users = static::getContainer()->get(UserRepository::class);

        $crawler = $client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        $block = $crawler->filter('section.online-players');
        self::assertCount(1, $block);
        self::assertSame('Online now', trim($block->filter('h2')->text()));
        $frame = $block->filter('turbo-frame#online-now');
        self::assertSame('/users/online', $frame->attr('src'));
        self::assertSame('Loading who is online…', trim($frame->filter('.loading-line')->text()));
        self::assertCount(0, $block->filter('.online-player'));
        self::assertStringContainsString('Could not load who is online. <button', $crawler->filter('template[data-live-frame-target="error"]')->html());
        self::assertStringContainsString('Could not load who is online: no connection.', $crawler->filter('template[data-live-frame-target="offline"]')->html());

        if ($users->countActive() > UserService::LIST_PAGE_SIZE) {
            $crawler = $client->request('GET', '/users?page=2');
            self::assertCount(0, $crawler->filter('section.online-players'));
        }
    }

    /** design/daylight README "Online now: when it could not load": the link of the loaded box, for who sees the servers there. */
    public function testTheFailedLineLeadsToTheServerTracker(): void
    {
        $client = static::createClient();

        $visitor = $client->request('GET', '/users');
        self::assertStringNotContainsString('Server Tracker', $visitor->filter('template[data-live-frame-target="error"]')->html());

        $client->request('GET', '/login/test/player2');
        $member = $client->request('GET', '/users');
        self::assertStringContainsString('<a href="/servers">Server Tracker</a>', $member->filter('template[data-live-frame-target="error"]')->html());
        self::assertStringNotContainsString('Server Tracker', $member->filter('template[data-live-frame-target="offline"]')->html(), 'it leads nowhere without a connection');
    }

    public function testTheOnlineFragmentListsRecentPlayers(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $users = $container->get(UserRepository::class);
        $presence = $container->get(UserPresenceRepository::class);
        // referee: heartbeat just now; teamleader: an hour ago, outside the window.
        $presence->touch($users->findOneBy(['username' => 'referee1']), new DateTimeImmutable());
        $presence->touch($users->findOneBy(['username' => 'teamleader1']), new DateTimeImmutable('-1 hour'));

        $crawler = $client->request('GET', '/users/online');

        self::assertResponseIsSuccessful();
        $frame = $crawler->filter('turbo-frame#online-now');
        self::assertCount(1, $frame);
        $names = $frame->filter('.online-player__name')->each(static fn ($node): string => $node->text());
        self::assertContains('referee1', $names);
        self::assertNotContains('teamleader1', $names);
        // The same for every viewer: nothing in it says who asks.
        self::assertStringNotContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    /** design/daylight page "players": what the list is for stands above it, its heading on the page. */
    public function testTheHeadSaysWhatTheListIsFor(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/users');

        self::assertSame('Community', trim($crawler->filter('.page-header .page-kicker')->text()));
        $lede = $crawler->filter('.page-header .page-lede');
        self::assertMatchesRegularExpression('/^\d+ registered players\. See who is around and send them a message to arrange a match\. Activity counts /', trim($lede->text()));
        self::assertCount(1, $lede->filter('.wide-only'), 'phones have no Activity column');
        $section = $crawler->filter('section.page-section[aria-labelledby="all-players-title"]');
        self::assertSame('All players', trim($section->filter('.section-head > h2')->text()));
        self::assertSame('Callsign', trim($section->filter('thead th')->first()->text()));
        self::assertStringContainsString('visually-hidden', (string) $section->filter('caption')->attr('class'));
        self::assertSame('League table', trim($client->request('GET', '/teams')->filter('.page-header .page-kicker')->text()));
    }

    /** design/daylight README "Players: every column sorts". */
    public function testTheMostRecentlySeenComeFirstAndEveryHeadingSorts(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/users');

        self::assertSelectorTextSame('#player-list .section-lede', 'Most recently seen first; players never seen are at the end.');
        self::assertSelectorTextContains('.page-lede', 'Last seen is the last visit to this website.');
        $heads = $crawler->filter('#player-list thead th');
        self::assertSame(
            ['callsign-asc', 'team-asc', 'country-asc', 'rating-desc', 'activity-desc', 'joined-desc', 'seen-asc'],
            $heads->filter('a')->each(static fn($link): string => str_replace('/users?sort=', '', (string) $link->attr('href'))),
        );
        self::assertSame(
            [null, null, null, null, null, null, 'descending'],
            $heads->each(static fn($th): ?string => $th->attr('aria-sort')),
        );

        $crawler = $client->click($heads->filter('a')->first()->link());
        self::assertSame('ascending', $crawler->filter('#player-list thead th')->first()->attr('aria-sort'));
        self::assertSelectorTextSame('#player-list .section-lede', 'By callsign, A to Z.');
        self::assertStringEndsWith('sort=callsign-desc', (string) $crawler->filter('#player-list thead th a')->first()->attr('href'));
        self::assertStringContainsString('sort=callsign-asc', (string) $crawler->filter('.pagination a[rel="next"]')->attr('href'));
    }

    public function testTheBansAreOneLinkBelowTheList(): void
    {
        $client = static::createClient();

        // Also after a search without a hit: the list of bans belongs to the page.
        foreach (['/users', '/users?page=2', '/users?q=nobody-at-all'] as $address) {
            $link = $client->request('GET', $address)->filter('main > p.page-foot:last-child a');

            self::assertSame(['Bans'], $link->extract(['_text']), $address);
            self::assertSame('/bans', $link->attr('href'), $address);
        }
    }

    public function testAnUnknownOrderIsTheFirstOne(): void
    {
        static::createClient()->request('GET', '/users?sort=shoe-size');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#player-list .section-lede', 'Most recently seen first');
    }
}
