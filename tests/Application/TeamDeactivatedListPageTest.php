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
 * Deactivated teams in a list of their own (design/daylight/README.md
 * "Deactivated teams in their own list", page teams-deactivated): one public
 * page, the same for every viewer, linked under the Inactive tab.
 */
final class TeamDeactivatedListPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        // Only the teams of each test are deactivated.
        $this->entityManager->createQuery('UPDATE App\Entity\TeamEntity t SET t.isDeactivated = false')->execute();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheInactiveTabLinksToTheDeactivatedTeamsWithTheirCount(): void
    {
        $this->deactivatedTeam('Night Shift', lastMatch: '2026-07-12 12:00');
        $this->deactivatedTeam('Day Shift', lastMatch: '2026-05-01 12:00');

        $crawler = $this->client->request('GET', '/teams/inactive');

        $link = $crawler->filter('main p.page-foot a');
        self::assertCount(1, $link);
        self::assertSame('Deactivated teams (2)', $this->squash($link->text()));
        self::assertSame('/teams/deactivated', $link->attr('href'));
        self::assertCount(0, $this->client->request('GET', '/teams')->filter('main p.page-foot'), 'only under the Inactive tab');
    }

    public function testTheSentenceUnderTheTitleLooksAsOnEveryPage(): void
    {
        $crawler = $this->client->request('GET', '/teams/deactivated');

        self::assertCount(1, $crawler->filter('.page-header p.page-lede'));
    }

    public function testNoLinkWithoutDeactivatedTeams(): void
    {
        $crawler = $this->client->request('GET', '/teams/inactive');

        self::assertCount(0, $crawler->filter('main p.page-foot'));
    }

    public function testTheListShowsEachTeamMostRecentMatchFirst(): void
    {
        $older = $this->deactivatedTeam('Day Shift', lastMatch: '2026-05-01 12:00');
        $never = $this->deactivatedTeam('Ghost');
        $recent = $this->deactivatedTeam('Night Shift', lastMatch: '2026-07-12 12:00', deactivatedAt: '2026-08-03 12:00');

        $crawler = $this->client->request('GET', '/teams/deactivated');

        self::assertResponseIsSuccessful();
        self::assertSame(['Teams', 'Deactivated teams'], $crawler->filter('nav.breadcrumb li')->each(fn(Crawler $li): string => $this->squash($li->text())));
        self::assertSame('Deactivated teams', $this->squash($crawler->filter('main h1')->text()));
        self::assertSame('They have no members and are not ranked. Their pages, matches and ratings stay. Only an admin can reactivate a team, from its page, with a new captain.', $this->squash($crawler->filter('main .page-header p')->text()));
        self::assertSame(['Team', 'Last rating', 'Last match', 'Deactivated'], $crawler->filter('table thead th')->each(fn(Crawler $th): string => $this->squash($th->text())));
        self::assertSame([$recent->name, $older->name, $never->name], $crawler->filter('tbody th[scope="row"] a')->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame(sprintf('/teams/%d/show', $recent->id), $crawler->filter('tbody th[scope="row"] a')->first()->attr('href'));

        $rows = $crawler->filter('tbody tr');
        // How long ago it was depends on the day the test runs.
        $withoutAge = fn(Crawler $td): string => (string) preg_replace('/ (\d+ \w+ ago|yesterday)$/', ' (age)', $this->squash($td->text()));
        self::assertSame('deactivated 3 Aug 2026 · last match 12 Jul 2026', $this->squash($rows->eq(0)->filter('th .row-meta')->text()));
        self::assertSame(['12 Jul 2026 (age)', '3 Aug 2026'], $rows->eq(0)->filter('td.col-wide')->each($withoutAge));
        // Teams deactivated before the app recorded it have no date.
        self::assertSame('last match 1 May 2026', $this->squash($rows->eq(1)->filter('th .row-meta')->text()));
        self::assertSame(['1 May 2026 (age)', 'not recorded'], $rows->eq(1)->filter('td.col-wide')->each($withoutAge));
        self::assertSame('no match yet', $this->squash($rows->eq(2)->filter('th .row-meta')->text()));
    }

    /** Reached from a bookmark after the last reactivation, the page says so instead of describing nobody. */
    public function testAnEmptyListSaysSo(): void
    {
        $crawler = $this->client->request('GET', '/teams/deactivated');

        self::assertResponseIsSuccessful();
        self::assertSame('No team is deactivated right now.', $this->squash($crawler->filter('main .page-header p')->text()));
        self::assertCount(0, $crawler->filter('main table'));
    }

    /** Both lists are part of Teams in the menu. */
    public function testTheMenuMarksTeamsOnTheOtherLists(): void
    {
        foreach (['/teams/inactive', '/teams/deactivated'] as $path) {
            $crawler = $this->client->request('GET', $path);
            self::assertSame('/teams', $crawler->filter('a.nav--item.is-active')->attr('href'), $path);
        }
    }

    /** The admins' old page for every team is gone: each team is reactivated from its page. */
    public function testTheOldReactivatePageAndItsButtonAreGone(): void
    {
        $this->deactivatedTeam('Night Shift', lastMatch: '2026-07-12 12:00');
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', '/teams');
        self::assertCount(0, $crawler->filter('main a[href="/teams/reactivate"]'));

        $this->client->request('GET', '/teams/reactivate');
        self::assertResponseStatusCodeSame(404);
    }

    private function deactivatedTeam(string $label, ?string $lastMatch = null, ?string $deactivatedAt = null): TeamEntity
    {
        $utc = new DateTimeZone('UTC');
        $team = new TeamEntity();
        $team->name = sprintf('%s %s', $label, bin2hex(random_bytes(3)));
        $team->created = new DateTimeImmutable('2020-01-01', $utc);
        $team->isDeactivated = true;
        $team->deactivatedAt = $deactivatedAt === null ? null : new DateTimeImmutable($deactivatedAt, $utc);
        $this->entityManager->persist($team);
        if ($lastMatch !== null) {
            $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
            self::assertInstanceOf(UserEntity::class, $referee);
            $match = new MatchEntity($referee);
            $match->timestamp = new DateTimeImmutable($lastMatch, $utc);
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->newRating = 1187;
            $match->addResult($result);
            $this->entityManager->persist($match);
        }
        $this->entityManager->flush();

        return $team;
    }

    private function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
