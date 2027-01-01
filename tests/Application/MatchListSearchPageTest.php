<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MapAliasEntity;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The search of the match list, folded behind one line (design/daylight README
 * "Matches: the search"). Its own teams and matches, in 1998 and 1999, so
 * nothing of the fixtures is found by accident; rolled back after each test.
 */
final class MatchListSearchPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    /** @var array<string, int> match ids by name */
    private array $matches = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();

        $ornen = $this->team('Qzx Ørnen');
        $labedz = $this->team('Qzx Łabędź');
        $third = $this->team('Qzx Third');
        [$other, $another] = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2);
        $this->matches = [
            'two' => $this->match('1999-03-10 20:00', $ornen, $labedz),
            'three' => $this->match('1999-07-01 20:00', $ornen, $third, $labedz),
            'new year' => $this->match('1998-12-31 23:30', $third, $other),
            'stranger' => $this->match('1999-01-15 20:00', $ornen, $another),
        ];
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheSearchIsFoldedUntilItIsUsed(): void
    {
        $page = $this->client->request('GET', '/matches');

        $fold = $page->filter('details.search-fold');
        self::assertNull($fold->attr('open'));
        self::assertSame('Search matches', trim($fold->filter('summary')->text()));
        self::assertCount(1, $fold->filter('summary svg[aria-hidden="true"]'));
        $form = $fold->filter('form.match-search');
        self::assertSame(['/matches', 'get', 'search'], [$form->attr('action'), $form->attr('method'), $form->attr('role')]);
        self::assertSame(['Team', 'Against (optional)', 'Map', 'When'], $this->labels($page));
        self::assertCount(1, $page->filter('details.search-fold ~ table.match-table, details.search-fold ~ * table.match-table'));
        self::assertCount(1, $page->filter('.match-list-intro'), 'the whole list keeps its introduction');
        self::assertCount(0, $page->filter('#matches-found-title'));

        self::assertNotNull($this->client->request('GET', '/matches?team=qzx')->filter('details.search-fold')->attr('open'));
    }

    public function testWhenOffersAnyTimeTheLastTwelveMonthsAndEveryYearWithMatches(): void
    {
        $options = $this->client->request('GET', '/matches')->filter('#match-when option')
            ->each(static fn(Crawler $option): array => [$option->attr('value'), trim($option->text())]);

        self::assertSame([['', 'Any time'], ['last-12-months', 'Last 12 months']], array_slice($options, 0, 2));
        $years = array_slice($options, 2);
        // The newest match need not be of this year: not in January.
        self::assertGreaterThanOrEqual(2026, (int) $years[0][0]);
        self::assertSame(
            array_map(static fn(int $year): array => [(string) $year, (string) $year], range((int) $years[0][0], 1998)),
            $years,
            'every year from the newest match to the oldest',
        );
    }

    public function testATeamFindsItsMatchesWhateverTheCaseAndTheAccents(): void
    {
        $page = $this->search('team=ORNEN');

        self::assertSame('Matches of teams matching “ORNEN”', $this->title($page));
        self::assertSame('3 matches found, newest first. Show all matches', $this->found($page));
        self::assertSame(['three', 'two', 'stranger'], $this->rows($page));
        self::assertSame('ORNEN', $page->filter('#match-team')->attr('value'));
        self::assertCount(0, $page->filter('.match-list-intro'));
    }

    public function testTwoTeamsFindTheMatchesInWhichBothPlayed(): void
    {
        $page = $this->search('team=ornen&against=labedz');

        self::assertSame('Matches of “ornen” against “labedz”', $this->title($page));
        self::assertSame(['three', 'two'], $this->rows($page));
        self::assertSame(['ornen', 'labedz'], [$page->filter('#match-team')->attr('value'), $page->filter('#match-against')->attr('value')]);
    }

    public function testOneTeamNeverFillsBothFields(): void
    {
        self::assertSame(['three', 'two'], $this->rows($this->search('team=ornen&against=qzx')), 'not the match against a stranger');

        $page = $this->search('team=qzx+ornen&against=ornen');
        self::assertSame('No matches of “qzx ornen” against “ornen”', $this->title($page));
        self::assertSame('Try fewer letters. Show all matches', $this->found($page));
        self::assertCount(0, $page->filter('table.match-table'));
    }

    /** The search finds league teams; a side with only a color comes along with its opponent. */
    public function testAMatchAgainstAColourIsFoundByItsTeamAndShowsBothSides(): void
    {
        $id = $this->match('1999-09-01 20:00', $this->team('Qzx Lonely'));
        $match = $this->entityManager->find(MatchEntity::class, $id);
        $red = new MatchResultEntity();
        $red->teamColor = 'red';
        $match->addResult($red);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $sides = $this->search('team=lonely')->filter('.match-table__team')->each(static fn(Crawler $side): string => trim($side->text()));

        self::assertSame(['Qzx Lonely, winner', 'Red'], $sides);
    }

    public function testAYearLinksItsMonths(): void
    {
        $page = $this->search('team=qzx&when=1999');

        self::assertSame('Matches of teams matching “qzx” in 1999', $this->title($page));
        self::assertSame(['three', 'two', 'stranger'], $this->rows($page));
        $months = $page->filter('nav.match-search__months');
        self::assertSame('Months of 1999', $months->attr('aria-label'));
        self::assertSame(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], $months->filter('a')->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame('December 1999', $months->filter('a')->last()->attr('aria-label'));
        self::assertSame('/matches?team=qzx&when=1999-12', $months->filter('a')->last()->attr('href'));
        self::assertSame(['1999'], $page->filter('#match-when option[selected]')->each(static fn(Crawler $o): string => (string) $o->attr('value')));
    }

    public function testAMonthEndsAtMidnightUtcAndIsOfferedWhileChosen(): void
    {
        $page = $this->search('team=qzx&when=1998-12');

        self::assertSame('Matches of teams matching “qzx” in December 1998', $this->title($page));
        self::assertSame(['new year'], $this->rows($page));
        self::assertSame([['1998-12', 'December 1998']], $page->filter('#match-when option[selected]')->each(static fn(Crawler $o): array => [$o->attr('value'), trim($o->text())]));
        self::assertCount(0, $page->filter('nav.match-search__months'));
    }

    public function testNoMatchInAPeriodSaysSoWithoutAskingForFewerLetters(): void
    {
        $page = $this->search('when=1970');

        self::assertSame('No matches in 1970', $this->title($page));
        self::assertSame('Show all matches', $this->found($page));
        self::assertCount(0, $page->filter('nav.match-search__months'), 'no way into empty months');
    }

    public function testTheResultTakesTheFocusOnItsFirstPage(): void
    {
        $title = $this->search('team=qzx')->filter('#matches-found-title');

        self::assertSame(['-1', 'matches-found', ''], [$title->attr('tabindex'), $title->attr('aria-describedby'), $title->attr('autofocus')]);
        self::assertStringStartsWith('Matches of teams matching “qzx”', $this->client->getCrawler()->filter('title')->text());
    }

    public function testThePagesKeepTheSearch(): void
    {
        $page = $this->search('team=e');

        $links = $page->filter('nav.pagination a[href*="page="]');
        self::assertGreaterThan(0, $links->count(), 'the fixtures hold more than one page of matches with an e');
        foreach ($links as $link) {
            self::assertInstanceOf(DOMElement::class, $link);
            self::assertStringContainsString('team=e', (string) $link->getAttribute('href'));
        }
        self::assertNull($this->client->request('GET', '/matches?team=e&page=2')->filter('#matches-found-title')->attr('autofocus'));
    }

    public function testWhatMakesNoSenseShowsTheWholeList(): void
    {
        foreach (['/matches?when=soon', '/matches?when=2013-13', '/matches?team=%20%20', '/matches?team=%C3%28', '/matches?map=%20', '/matches?map=%C3%28', '/matches?when=fall-9999'] as $address) {
            $page = $this->client->request('GET', $address);
            self::assertResponseIsSuccessful($address);
            self::assertNull($page->filter('details.search-fold')->attr('open'), $address);
            self::assertCount(1, $page->filter('.match-list-intro'), $address);
        }
    }

    public function testTheTextIsShownAsText(): void
    {
        $page = $this->search('team=%3Cb%3Eqzx');

        self::assertSame('No matches of teams matching “<b>qzx”', $this->title($page));
        self::assertCount(0, $page->filter('#matches-found-title b'));
    }

    public function testAMapFindsItsMatchesHoweverItIsWritten(): void
    {
        $this->playedOn(['two' => 'QzxHix', 'three' => 'qzxhix', 'new year' => 'QzxPillbox']);

        foreach (['QzxHix', 'QZXHIX', '%20qzxhix%20'] as $asked) {
            $page = $this->search('map=' . $asked);
            self::assertSame('Matches on qzxhix', $this->title($page), $asked);
            self::assertSame('2 matches found, newest first. Show all matches', $this->found($page));
            self::assertSame(['three', 'two'], $this->rows($page), 'not the match without a map');
            self::assertSame([['qzxhix', 'qzxhix']], $this->chosen($page, 'map'));
        }
        self::assertCount(3, $page->filter('table.match-table tbody')->first()->filter('.match-table__team'), 'every side of a match');
    }

    public function testAMapGoesTogetherWithTheTeamsAndWhen(): void
    {
        $this->playedOn(['two' => 'QzxHix', 'three' => 'QzxHix', 'new year' => 'QzxHix', 'stranger' => 'QzxPillbox']);

        $page = $this->search('team=ornen&map=QzxHix');
        self::assertSame('Matches of teams matching “ornen” on QzxHix', $this->title($page));
        self::assertSame(['three', 'two'], $this->rows($page));

        $page = $this->search('team=ornen&against=third&map=QzxHix&when=1999');
        self::assertSame('Matches of “ornen” against “third” on QzxHix in 1999', $this->title($page));
        self::assertSame(['three'], $this->rows($page));
        self::assertSame('/matches?team=ornen&against=third&map=QzxHix&when=1999-12', $page->filter('nav.match-search__months a')->last()->attr('href'));
    }

    public function testASeasonIsOfferedWhileChosen(): void
    {
        $this->playedOn(['two' => 'QzxHix', 'three' => 'QzxHix', 'stranger' => 'QzxHix']);

        $page = $this->search('map=QzxHix&when=winter-1999');

        self::assertSame('Matches on QzxHix in Winter 1999', $this->title($page));
        self::assertSame(['two', 'stranger'], $this->rows($page));
        self::assertSame([['winter-1999', 'Winter 1999']], $this->chosen($page, 'when'));
        self::assertCount(0, $page->filter('nav.match-search__months'));
        self::assertStringNotContainsString('Winter', $this->client->request('GET', '/matches')->filter('#match-when')->text());
    }

    public function testNamesThatCountAsOneMapAreFoundTogetherUntilTheRuleIsTakenBack(): void
    {
        $this->playedOn(['two' => 'QzxHix', 'three' => 'QzxHix-2026']);
        $this->entityManager->persist(new MapAliasEntity('QzxHix-2026', 'QzxHix'));
        $this->entityManager->flush();

        foreach (['QzxHix', 'qzxhix-2026'] as $asked) {
            $page = $this->search('map=' . $asked);
            self::assertSame('Matches on QzxHix', $this->title($page), $asked);
            self::assertSame(['three', 'two'], $this->rows($page), $asked);
        }
        self::assertStringNotContainsString('QzxHix-2026', $page->filter('#match-map')->text());

        $this->entityManager->createQuery('DELETE FROM ' . MapAliasEntity::class)->execute();
        self::assertSame(['three'], $this->rows($this->search('map=QzxHix-2026')));
        self::assertSame(['two'], $this->rows($this->search('map=QzxHix')));
    }

    public function testMapsOfferEachMapOnceByTheAlphabet(): void
    {
        $this->entityManager->createQuery('UPDATE ' . MatchEntity::class . ' m SET m.map = NULL')->execute();
        $this->playedOn(['two' => 'pillbox', 'three' => 'HiX', 'new year' => '2026', 'stranger' => '0']);

        $page = $this->client->request('GET', '/matches');

        self::assertSame(['Team', 'Against (optional)', 'Map', 'When'], $this->labels($page));
        self::assertSame(
            [['', 'Any map'], ['0', '0'], ['2026', '2026'], ['HiX', 'HiX'], ['pillbox', 'pillbox']],
            $page->filter('#match-map option')->each(static fn(Crawler $option): array => [$option->attr('value'), $option->text()]),
        );
        foreach (['0' => 'stranger', '2026' => 'new year'] as $map => $match) {
            self::assertSame([$match], $this->rows($this->search('map=' . $map)), (string) $map);
        }
        // As numbers, these two would be the same.
        self::assertSame([['02026', '02026']], $this->chosen($this->search('map=02026'), 'map'));
    }

    public function testWithoutAnyKnownMapThereIsNoFieldUnlessOneIsAskedFor(): void
    {
        $this->entityManager->createQuery('UPDATE ' . MatchEntity::class . ' m SET m.map = NULL')->execute();

        $page = $this->client->request('GET', '/matches');
        self::assertCount(0, $page->filter('#match-map'));
        self::assertCount(0, $page->filter('.match-search--map'));

        $page = $this->search('map=foo');
        self::assertSame('No matches on foo', $this->title($page));
        self::assertSame('Show all matches', $this->found($page));
        self::assertSame([['foo', 'foo']], $this->chosen($page, 'map'));
        self::assertCount(1, $page->filter('form.match-search--map'));
    }

    public function testNoMatchOfATeamOnAMapAsksForFewerLettersOrAnyMap(): void
    {
        $this->playedOn(['new year' => 'QzxHix']);

        self::assertSame('Try fewer letters or any map. Show all matches', $this->found($this->search('team=ornen&map=QzxHix')));
        self::assertSame('No matches on QzxHix in Fall 1999', $this->title($this->search('map=QzxHix&when=fall-1999')));
    }

    public function testThePagesKeepTheMap(): void
    {
        $this->entityManager->createQuery('UPDATE ' . MatchEntity::class . " m SET m.map = 'QzxHix'")->execute();

        $page = $this->search('map=qzxhix');

        self::assertGreaterThan(0, $page->filter('nav.pagination a[href*="page=2"]')->count(), 'the fixtures hold more than one page of matches');
        self::assertStringContainsString('map=qzxhix', (string) $page->filter('nav.pagination a[href*="page=2"]')->attr('href'));
    }

    public function testTheNameOfAMapIsText(): void
    {
        $this->playedOn(['two' => '<b>qzx</b>']);

        $page = $this->search('team=%3Ci%3E&map=' . rawurlencode('<b>qzx</b>'));

        self::assertSame('No matches of teams matching “<i>” on <b>qzx</b>', $this->title($page));
        self::assertSame('<b>qzx</b>', $page->filter('#matches-found-title > bdi')->text());
        self::assertCount(0, $page->filter('#matches-found-title b, #matches-found-title i, #match-map b'));
        self::assertStringStartsWith('No matches of teams matching “<i>” on <b>qzx</b>', $page->filter('title')->text());
    }

    /** @param array<string, string> $maps match of this test => map */
    private function playedOn(array $maps): void
    {
        foreach ($maps as $match => $map) {
            $this->entityManager->find(MatchEntity::class, $this->matches[$match])->map = $map;
        }
        $this->entityManager->flush();
    }

    /** @return list<array{string, string}> value and text of what a field has chosen */
    private function chosen(Crawler $page, string $field): array
    {
        return $page->filter("#match-$field option[selected]")->each(static fn(Crawler $option): array => [(string) $option->attr('value'), $option->text()]);
    }

    /** @return list<string> */
    private function labels(Crawler $page): array
    {
        return $page->filter('form.match-search label')->each(static fn(Crawler $label): string => trim(preg_replace('/\s+/', ' ', $label->text())));
    }

    private function search(string $query): Crawler
    {
        $page = $this->client->request('GET', '/matches?' . $query);
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function title(Crawler $page): string
    {
        return trim($page->filter('#matches-found-title')->text());
    }

    private function found(Crawler $page): string
    {
        return trim(preg_replace('/\s+/', ' ', $page->filter('#matches-found')->text()));
    }

    /** @return list<string> the names of this test's matches, as listed */
    private function rows(Crawler $page): array
    {
        $names = array_flip($this->matches);

        return array_values(array_filter($page->filter('table.match-table th[scope="rowgroup"] a[href$="/show"]')->each(
            static fn(Crawler $a): ?string => $names[(int) preg_replace('~\D~', '', (string) $a->attr('href'))] ?? null,
        )));
    }

    private function team(string $name): TeamEntity
    {
        $team = new TeamEntity();
        $team->name = $name;
        $this->entityManager->persist($team);

        return $team;
    }

    private function match(string $playedUtc, TeamEntity ...$teams): int
    {
        $match = new MatchEntity($this->persona('referee1'));
        $match->timestamp = new DateTimeImmutable($playedUtc . ' UTC');
        $match->duration = new DateInterval('PT30M');
        foreach ($teams as $place => $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->score = 10 - $place;
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return (int) $match->id;
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }
}
