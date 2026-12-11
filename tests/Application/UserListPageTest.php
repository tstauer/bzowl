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
