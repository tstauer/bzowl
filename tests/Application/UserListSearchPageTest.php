<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Enum\PlayerSortEnum;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** The search on top of the player list (design/daylight README "Players: the search"). */
final class UserListSearchPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testTheSearchStandsAboveOnlineNow(): void
    {
        $crawler = $this->client->request('GET', '/users');

        $form = $crawler->filter('form.player-search');
        self::assertSame(['/users', 'get', 'search'], [$form->attr('action'), $form->attr('method'), $form->attr('role')]);
        self::assertSame(['Callsign, team or BZID', 'Show'], $form->filter('label')->each(static fn(Crawler $label): string => trim($label->text())));
        self::assertSame(['All', 'On a team', 'No team'], $form->filter('option')->each(static fn(Crawler $option): string => trim($option->text())));
        self::assertSame('', (string) $form->filter('input[type="search"]')->attr('value'));
        self::assertCount(0, $form->filter('input[type="hidden"]'), 'the address stays short');
        self::assertCount(1, $crawler->filter('details.search-fold ~ section.online-players'));
        self::assertSelectorTextSame('#all-players-title', 'All players');
    }

    public function testTheSearchIsFoldedUntilItIsUsed(): void
    {
        // Most come for who is around: the search waits behind one line.
        $fold = $this->client->request('GET', '/users')->filter('details.search-fold');
        self::assertNull($fold->attr('open'));
        self::assertSame('Search players', trim($fold->filter('summary')->text()));
        self::assertCount(1, $fold->filter('summary svg[aria-hidden="true"]'));
        self::assertCount(1, $fold->filter('form.player-search'));

        foreach (['/users?q=referee', '/users?show=without', '/users?q=nobody-at-all'] as $address) {
            self::assertNotNull($this->client->request('GET', $address)->filter('details.search-fold')->attr('open'), $address);
        }
    }

    public function testACallsignFindsItsPlayer(): void
    {
        $crawler = $this->client->request('GET', '/users');
        $crawler = $this->client->submit($crawler->filter('form.player-search')->form(['q' => 'FEREE1']));

        self::assertResponseIsSuccessful();
        self::assertContains('referee1', $this->callsigns($crawler));
        foreach ($this->rows($crawler) as $text) {
            self::assertStringContainsString('feree1', mb_strtolower($text));
        }
        self::assertSelectorTextSame('#all-players-title', 'Players matching “FEREE1”');
        self::assertSelectorTextSame('#player-list caption', 'Players matching “FEREE1”');
        self::assertStringStartsWith('Players matching “FEREE1”', $crawler->filter('title')->text());
        self::assertSame('FEREE1', $crawler->filter('form.player-search input[name="q"]')->attr('value'));
        self::assertCount(0, $crawler->filter('section.online-players, .page-lede'), 'only the players asked for');
        self::assertSame('/users', $crawler->filter('.player-search__found a')->attr('href'));
    }

    public function testATeamFindsItsMembers(): void
    {
        $team = $this->users()->createActiveQueryBuilder()
            ->andWhere('u.team IS NOT NULL')->setMaxResults(1)->getQuery()->getSingleResult()->team;
        $members = array_map(
            static fn(UserEntity $member): string => $member->username,
            $this->users()->findBy(['team' => $team, 'status' => 'active']),
        );

        $crawler = $this->client->request('GET', '/users?' . http_build_query(['q' => $team->name]));

        self::assertSame([], array_diff($members, $this->callsigns($crawler)));
        foreach ($this->rows($crawler) as $text) {
            self::assertStringContainsString($team->name, $text);
        }
        self::assertSelectorTextContains('.player-search__found', count($this->rows($crawler)) . ' player');
    }

    public function testPlayersWithoutATeam(): void
    {
        $crawler = $this->client->request('GET', '/users');
        $crawler = $this->client->submit($crawler->filter('form.player-search')->form(['show' => 'without']));

        self::assertSelectorTextSame('#all-players-title', 'Players without a team');
        self::assertSelectorTextContains('.player-search__found', $this->users()->countActiveTeamless() . ' players found.');
        self::assertSame('without', $crawler->filter('form.player-search option[selected]')->attr('value'));
        $teams = $crawler->filter('#player-list tbody td.col-team .no-value');
        self::assertCount($crawler->filter('#player-list tbody tr')->count(), $teams);
        self::assertSame(['no team'], array_unique($teams->each(static fn(Crawler $cell): string => trim($cell->text()))));
        self::assertCount(0, $crawler->filter('#player-list tbody td a[href^="/teams/"]'));

        $this->client->request('GET', '/users?show=with&q=e');
        self::assertSelectorTextSame('#all-players-title', 'Players on a team matching “e”');
    }

    /** A number alone would not show why the player is in the list. */
    public function testTheBzidFindsItsPlayerAndShows(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $player = $this->player('referee1');
        $before = $player->bzbbId;
        $player->bzbbId = '987654321';
        $entityManager->flush();

        try {
            $found = $this->client->request('GET', '/users?q=987654321');
            self::assertSame(['referee1'], $this->callsigns($found));
            self::assertSelectorTextContains('.player-search__found', '1 player found.');
            self::assertSame('BZID 987654321', trim($found->filter('#player-list tbody .player-cell__bzid')->text()));

            $part = $this->client->request('GET', '/users?q=98765432');
            self::assertSame([], $this->callsigns($part));
            self::assertCount(0, $this->client->request('GET', '/users')->filter('.player-cell__bzid'));
        } finally {
            $player = $this->player('referee1');
            $player->bzbbId = $before;
            static::getContainer()->get(EntityManagerInterface::class)->flush();
        }
    }

    public function testNobodyFound(): void
    {
        $crawler = $this->client->request('GET', '/users?q=nobody-is-called-this&show=without');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#all-players-title', 'No player without a team matches “nobody-is-called-this”');
        self::assertSame('Try fewer letters. Show all players', trim($crawler->filter('.player-search__found')->text()));
        self::assertCount(0, $crawler->filter('#player-list, table'));
    }

    /** Sorting and turning the page stay within the search, and a new search keeps the order. */
    public function testTheOrderAndThePagesKeepTheSearch(): void
    {
        $crawler = $this->client->request('GET', '/users?q=e&show=with&sort=rating-desc');

        self::assertSame('/users?q=e&show=with&sort=callsign-asc', $crawler->filter('#player-list thead th a')->first()->attr('href'));
        $orders = json_decode((string) $crawler->filter('[data-sortable-list-orders-value]')->attr('data-sortable-list-orders-value'), true);
        self::assertCount(count(PlayerSortEnum::cases()), $orders);
        foreach ($orders as $value => $order) {
            self::assertSame('/users?q=e&show=with&sort=' . $value, $order['url']);
        }
        $next = $crawler->filter('.pagination a[rel="next"]');
        self::assertCount(1, $next, 'Fixture: more than one page has an e.');
        $second = $this->client->click($next->link());
        self::assertSame('e', $second->filter('form.player-search input[name="q"]')->attr('value'));
        self::assertSelectorTextSame('#all-players-title', 'Players on a team matching “e”');

        self::assertSame('rating-desc', $second->filter('form.player-search input[type="hidden"][name="sort"]')->attr('value'));
        self::assertCount(0, $second->filter('form.player-search input[name="page"]'), 'a new search starts on its first page');
    }

    /** After the search the reader stands at the answer, not at the top of the page again. */
    public function testTheResultTakesTheFocusOnItsFirstPage(): void
    {
        self::assertCount(0, $this->client->request('GET', '/users')->filter('[autofocus]'));

        $title = $this->client->request('GET', '/users?q=e')->filter('#all-players-title');
        self::assertNotNull($title->attr('autofocus'));
        self::assertSame(['-1', 'players-found'], [$title->attr('tabindex'), $title->attr('aria-describedby')]);

        self::assertCount(0, $this->client->request('GET', '/users?q=e&page=2')->filter('[autofocus]'));
    }

    public function testWhatMakesNoSenseShowsTheWholeList(): void
    {
        foreach (['?q=', '?q=+&show=', '?show=captains', '?show=all&q=%FF'] as $query) {
            $crawler = $this->client->request('GET', '/users' . $query);
            self::assertResponseIsSuccessful($query);
            self::assertSelectorTextSame('#all-players-title', 'All players', $query);
            self::assertCount(1, $crawler->filter('section.online-players'), $query);
        }
    }

    public function testTheTextIsShownAsText(): void
    {
        $crawler = $this->client->request('GET', '/users?' . http_build_query(['q' => '<b>{x}\'s</b>']));

        self::assertSelectorTextSame('#all-players-title', 'No player matches “<b>{x}\'s</b>”');
        self::assertCount(0, $crawler->filter('#all-players-title b'));
    }

    private function users(): UserRepository
    {
        return static::getContainer()->get(UserRepository::class);
    }

    private function player(string $callsign): UserEntity
    {
        return $this->users()->findOneBy(['username' => $callsign]);
    }

    /** @return list<string> */
    private function callsigns(Crawler $crawler): array
    {
        return $crawler->filter('#player-list tbody th.col-player a')->each(static fn(Crawler $link): string => trim($link->text()));
    }

    /** @return list<string> */
    private function rows(Crawler $crawler): array
    {
        return $crawler->filter('#player-list tbody tr')->each(static fn(Crawler $row): string => $row->text());
    }
}
