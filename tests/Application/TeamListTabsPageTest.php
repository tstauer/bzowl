<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The team list's folder tabs (design/daylight/README.md "Teams: Active and
 * Inactive tabs", pages teams and teams-inactive): Active ranks the teams that
 * played in the last 45 days or were founded in them; Inactive lists the
 * others, most recent match first, never played last, not ranked.
 */
final class TeamListTabsPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheBrowsersTabTellsTheListsAndTheTeamsApart(): void
    {
        $team = $this->team('Tab & Name', founded: '-2 days');
        $this->entityManager->flush();

        foreach (['/teams' => 'Teams', '/teams/inactive' => 'Inactive teams', '/teams/' . $team->id . '/show' => $team->name] as $path => $title) {
            $this->client->request('GET', $path);
            self::assertPageTitleSame($title . ' · BZOWL');
        }
    }

    public function testTheActiveTabRanksOnlyCurrentTeams(): void
    {
        $recent = $this->team('Recent', founded: '-10 years', lastMatch: '-3 days');
        $new = $this->team('New', founded: '-2 days');
        $paused = $this->team('Paused', founded: '-10 years', lastMatch: '-60 days');
        $never = $this->team('Never', founded: '-10 years');

        $crawler = $this->client->request('GET', '/teams');

        self::assertResponseIsSuccessful();
        $tabs = $crawler->filter('nav.folder-tabs[aria-label="Which teams"] a.folder-tab');
        self::assertCount(2, $tabs);
        self::assertSame('page', $tabs->eq(0)->attr('aria-current'));
        self::assertNull($tabs->eq(1)->attr('aria-current'));
        self::assertSame('/teams/inactive', $tabs->eq(1)->attr('href'));
        $names = $this->names($crawler);
        self::assertContains($recent->name, $names);
        self::assertContains($new->name, $names);
        self::assertNotContains($paused->name, $names);
        self::assertNotContains($never->name, $names);
        $newRow = $crawler->filter('tbody tr')->eq((int) array_search($new->name, $names, true));
        self::assertSame('0 members · no match yet', $this->squash($newRow->filter('th .row-meta')->text()));
        self::assertMatchesRegularExpression('/^Active \d+$/', $this->squash($tabs->eq(0)->text()));
        self::assertSame(sprintf('Active %d', count($names)), $this->squash($tabs->eq(0)->text()));
        self::assertStringStartsWith(sprintf('Teams that played in the last 45 days, or were founded in them: %d ranked by rating. Teams that stopped playing are under Inactive', count($names)), $this->squash($crawler->filter('p.tab-lede')->text()));
        // Only where the Activity column shows (tests/e2e/team_list_activity.spec.ts).
        self::assertSame('Activity counts the match minutes of the last 45 days, divided by 15: one 30-minute match makes 2.00.', $this->squash($crawler->filter('p.tab-lede .wide-only')->text()));
    }

    /** "Last match" between Activity and Members; on phones it stands under the name (README "Teams: the last match on the Active tab"). */
    /**
     * A shared rank repeats its number, "6" on each team, never "=6"
     * (docs/design/daylight.md "A shared rank or place").
     */
    /**
     * Joining belongs to the team's page, where its members and its way of
     * joining stand; the list reads the same for everybody.
     */
    public function testTheListOffersNoJoiningToAPlayerWithoutATeam(): void
    {
        $team = $this->team('Open', founded: '-2 days');
        self::assertTrue($team->isPubliclyJoinable);
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);
        self::assertInstanceOf(UserEntity::class, $player);
        self::assertNull($player->team);
        $this->client->loginUser($player);

        $crawler = $this->client->request('GET', '/teams');

        self::assertResponseIsSuccessful();
        self::assertContains($team->name, $this->names($crawler));
        self::assertCount(0, $crawler->filter('main a[href$="/join"]'));
        self::assertCount(6, $crawler->filter('main thead th'), 'no column for actions');
    }

    public function testASharedRankRepeatsItsNumber(): void
    {
        $crawler = $this->client->request('GET', '/teams');

        $ranks = $crawler->filter('td.col-rank')->each(fn(Crawler $cell): string => $this->squash($cell->text()));
        self::assertNotSame([], $ranks);
        foreach ($ranks as $rank) {
            self::assertMatchesRegularExpression('/^\d+$/', $rank);
        }
        self::assertLessThan(count($ranks), count(array_unique($ranks)), 'the fixtures have teams level on rating');
    }

    public function testTheActiveTabShowsEachTeamsLastMatch(): void
    {
        $recent = $this->team('Recent', founded: '-10 years', lastMatch: '-3 days');
        $new = $this->team('New', founded: '-2 days');

        $crawler = $this->client->request('GET', '/teams');

        self::assertSame(['#', 'Team', 'Rating', 'Activity', 'Last match', 'Members'], $crawler->filter('table thead th')->each(fn(Crawler $th): string => $this->squash($th->text())));
        $names = $this->names($crawler);
        $recentRow = $crawler->filter('tbody tr')->eq((int) array_search($recent->name, $names, true));
        $date = $this->squash($recentRow->filter('td.col-wide time')->text());
        self::assertMatchesRegularExpression('/^\d+ \w+ \d{4}$/', $date);
        $cell = $recentRow->filter('td.col-wide')->eq(1);
        self::assertSame($date . ' 3 days ago', $this->squash($cell->text()));
        self::assertSame('3 days ago', $cell->filter('.date-age')->text());
        self::assertSame(sprintf('0 members · last match %s', $date), $this->squash($recentRow->filter('th .row-meta')->text()));
        $page = $this->client->request('GET', sprintf('/teams/%d/show', $recent->id));
        $about = $page->filter('section[aria-labelledby="team-about-title"] dt')->each(fn(Crawler $dt): array => [$this->squash($dt->text()), $this->squash($dt->nextAll()->first()->text())]);
        self::assertContains(['Last match', $date . ' 3 days ago'], $about, 'the team page names the same last match');
        $newRow = $crawler->filter('tbody tr')->eq((int) array_search($new->name, $names, true));
        self::assertSame('0 members · no match yet', $this->squash($newRow->filter('th .row-meta')->text()));
        self::assertMatchesRegularExpression('/^none · founded \d+ \w+ \d{4}$/', $this->squash($newRow->filter('td.col-wide')->eq(1)->text()));
    }

    public function testTheInactiveTabListsTheOthersMostRecentFirstNeverPlayedLast(): void
    {
        $older = $this->team('Older', founded: '-10 years', lastMatch: '-400 days');
        $never = $this->team('Never', founded: '2004-11-20');
        $paused = $this->team('Paused', founded: '-10 years', lastMatch: '-60 days');
        $recent = $this->team('Recent', founded: '-10 years', lastMatch: '-3 days');

        $crawler = $this->client->request('GET', '/teams/inactive');

        self::assertResponseIsSuccessful();
        $tabs = $crawler->filter('nav.folder-tabs a.folder-tab');
        self::assertSame('page', $tabs->eq(1)->attr('aria-current'));
        self::assertSame('/teams', $tabs->eq(0)->attr('href'));
        self::assertSame('No match in the last 45 days, most recent first. They keep their pages, their matches and their last rating, but are not ranked; a match makes them active again.', $this->squash($crawler->filter('p.tab-lede')->text()));
        self::assertSame(['Team', 'Last rating', 'Last match', 'Members'], $crawler->filter('table thead th')->each(fn(Crawler $th): string => $this->squash($th->text())));
        $names = $this->names($crawler);
        self::assertNotContains($recent->name, $names);
        self::assertSame(sprintf('Inactive %d', count($names)), $this->squash($tabs->eq(1)->text()));
        $positions = array_map(static fn(TeamEntity $t): int|false => array_search($t->name, $names, true), [$paused, $older, $never]);
        self::assertSame($positions, array_values(array_filter($positions, 'is_int')), 'all three are listed');
        self::assertTrue($positions[0] < $positions[1] && $positions[1] < $positions[2], 'most recent first, never played after');

        self::assertStringEndsWith(' 2 months ago', $this->squash($crawler->filter('tbody tr')->eq($positions[0])->filter('td')->eq(1)->text()));
        $neverRow = $crawler->filter('tbody tr')->eq($positions[2]);
        self::assertSame('none · founded 20 Nov 2004', $this->squash($neverRow->filter('td')->eq(1)->text()));
        // On phones the facts stand under the name (.row-meta).
        self::assertSame('no match yet · 0 members', $this->squash($neverRow->filter('th .row-meta')->text()));
        self::assertMatchesRegularExpression('/^last match \d+ \w+ \d{4} · 0 members$/', $this->squash($crawler->filter('tbody tr')->eq($positions[0])->filter('th .row-meta')->text()));
        self::assertCount(0, $crawler->filter('td.col-rank'), 'nobody is ranked here');
    }

    public function testAnEmptyInactiveTabSaysSoInsteadOfAnEmptyTable(): void
    {
        $this->entityManager->createQuery('UPDATE App\Entity\TeamEntity t SET t.created = :now')
            ->setParameter('now', new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->execute();

        $crawler = $this->client->request('GET', '/teams/inactive');

        self::assertSame('Inactive 0', $this->squash($crawler->filter('nav.folder-tabs a.folder-tab')->eq(1)->text()));
        self::assertSame('No inactive teams: every team played a match in the last 45 days. A team that goes 45 days without one shows up here.', $this->squash($crawler->filter('p.tab-lede')->text()));
        self::assertCount(0, $crawler->filter('table'));
    }

    public function testWithoutActiveTeamsTheActivityIsNotExplained(): void
    {
        $this->entityManager->createQuery('UPDATE App\Entity\TeamEntity t SET t.created = :old')
            ->setParameter('old', new DateTimeImmutable('-10 years', new DateTimeZone('UTC')))
            ->execute();
        $this->entityManager->createQuery('DELETE FROM App\Entity\MatchResultEntity r')->execute();

        $crawler = $this->client->request('GET', '/teams');

        self::assertCount(0, $crawler->filter('table'));
        self::assertCount(0, $crawler->filter('p.tab-lede .wide-only'), 'no Activity column to explain');
    }

    /** Folded on both tabs (README "Teams: the rank legend folded"); the empty Inactive tab has no images to explain. */
    public function testBothTabsFoldTheRankLegendUnderTheTable(): void
    {
        $this->team('Paused', founded: '-10 years', lastMatch: '-60 days');

        foreach (['/teams', '/teams/inactive'] as $path) {
            $crawler = $this->client->request('GET', $path);
            $legend = $crawler->filter('main table + details.legend, main .table-wrapper + details.legend');
            self::assertCount(1, $legend, $path);
            self::assertNull($legend->attr('open'), 'folded');
            self::assertSame('What do the rank images mean?', $this->squash($legend->filter('summary')->text()));
            $items = $legend->filter('ul li');
            self::assertCount(13, $items);
            self::assertSame(['Rating 1900+', 'Rating 1800–1899'], [$this->squash($items->eq(0)->text()), $this->squash($items->eq(1)->text())]);
            self::assertSame('Rating below 800', $this->squash($items->eq(12)->text()));
            self::assertSame('1900', $items->eq(0)->filter('.rank')->attr('data-rank'));
            self::assertSame('700', $items->eq(12)->filter('.rank')->attr('data-rank'));
        }

        $this->entityManager->createQuery('UPDATE App\Entity\TeamEntity t SET t.created = :now')
            ->setParameter('now', new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->execute();
        self::assertCount(0, $this->client->request('GET', '/teams/inactive')->filter('details.legend'));
    }

    /** Its page says "not ranked" instead of a place nobody else counts it in. */
    public function testAnInactiveTeamsPageSaysNotRanked(): void
    {
        $paused = $this->team('Paused', founded: '-10 years', lastMatch: '-60 days');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $paused->id));

        $meta = $this->squash($crawler->filter('.team-head__meta')->text());
        self::assertStringContainsString('· not ranked', $meta);
        self::assertStringNotContainsString(' of ', $meta);
    }

    /** In the grey and lower case of every missing value (design/daylight README "Team: a new team before its first match"). */
    public function testATeamPageWithoutMatchesSaysNoneYet(): void
    {
        $never = $this->team('Never', founded: '-10 years');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $never->id));

        $lastMatch = $crawler->filterXPath('//section[@aria-labelledby="team-about-title"]//dt[normalize-space()="Last match"]/following-sibling::dd[1]');
        self::assertSame('none yet', $this->squash($lastMatch->text()));
        self::assertSame('none yet', $this->squash($lastMatch->filter('.no-value')->text()));
    }

    private function team(string $label, string $founded, ?string $lastMatch = null): TeamEntity
    {
        $utc = new DateTimeZone('UTC');
        $team = new TeamEntity();
        $team->name = sprintf('%s %s', $label, bin2hex(random_bytes(3)));
        $team->created = new DateTimeImmutable($founded, $utc);
        $this->entityManager->persist($team);
        if ($lastMatch !== null) {
            $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
            self::assertInstanceOf(UserEntity::class, $referee);
            $match = new MatchEntity($referee);
            $match->timestamp = new DateTimeImmutable($lastMatch, $utc);
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->newRating = 1250;
            $match->addResult($result);
            $this->entityManager->persist($match);
        }
        $this->entityManager->flush();

        return $team;
    }

    /** @return list<string> */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('main table tbody tr th[scope="row"] a, main table tbody tr td a.team-cell__name')
            ->each(static fn(Crawler $a): string => trim($a->text()));
    }

    private function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
