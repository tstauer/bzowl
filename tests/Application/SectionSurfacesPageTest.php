<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Service\Season;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The sections of a team's, a player's and a season's page: the heading stands on the
 * page, its content on one surface under it (docs/design/daylight.md "Lists
 * and tables are one surface with rows").
 */
final class SectionSurfacesPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function pages(): iterable
    {
        yield 'team' => ['team', ['team-about-title', 'team-stats-title', 'team-roster-title', 'team-matches-title', 'team-rating-title', 'team-opponents-title']];
        yield 'player' => ['player', ['player-stats-title', 'player-matches-title', 'player-rating-title']];
        yield 'season' => ['season', ['season-standings-title', 'season-stats-title', 'season-maps-title', 'season-leaderboard-title']];
        yield 'seasons' => ['seasons', ['season-standings-title', 'season-stats-title', 'season-leaderboard-title', 'past-seasons-title']];
    }

    /** The season's name and dates are the page's head, not a box of their own. */
    public function testASeasonsHeadStandsOnThePage(): void
    {
        $crawler = $this->client->request('GET', $this->url('season'));

        self::assertCount(1, $crawler->filter('main header.page-header.season-header > h1'));
        self::assertCount(0, $crawler->filter('main .card h1'));
    }

    /** @param list<string> $titles */
    #[DataProvider('pages')]
    public function testHeadingsStandAboveOneSurface(string $page, array $titles): void
    {
        $crawler = $this->client->request('GET', $this->url($page));
        self::assertResponseIsSuccessful();

        $sections = $crawler->filter('main section.page-section');
        if ($page === 'seasons') {
            // The running season lists its maps once a match has named one.
            $sections = $sections->reduce(static fn(Crawler $section): bool => $section->attr('aria-labelledby') !== 'season-maps-title');
        }
        self::assertSame($titles, $sections->each(static fn(Crawler $section): string => (string) $section->attr('aria-labelledby')));
        $sections->each(static function (Crawler $section): void {
            $title = (string) $section->attr('aria-labelledby');
            self::assertCount(1, $section->filter('.section-head > h2#' . $title));
            self::assertCount(0, $section->filter('.card h2'), $title . ': the heading stands on the page');
            self::assertGreaterThan(0, $section->filter('.card, .table-wrapper')->count(), $title . ': the content has a surface');
            // The folded list of rated matches belongs to the rating line above it.
            self::assertCount(0, $section->filter('.card .table-wrapper')->reduce(
                static fn(Crawler $table): bool => $table->closest('details') === null,
            ), $title . ': no frame within a frame');
        });
    }

    /** "Won 5:3 against …": the outcome is what people scan for. */
    #[TestWith(['team'])]
    #[TestWith(['player'])]
    public function testEveryMatchSaysItsOutcomeInBold(string $page): void
    {
        $rows = $this->client->request('GET', $this->url($page))->filter('.team-matches__table tbody .team-matches__match');

        self::assertGreaterThan(0, $rows->count());
        $rows->each(static function (Crawler $row): void {
            self::assertMatchesRegularExpression('/^(Won|Lost|Drawn|\d+(st|nd|rd|th) of \d+)$/', $row->filter('strong.match-outcome')->text());
        });
    }

    /**
     * The tips are plain text: the script sets them as text, so a tag would show
     * as written. The league's names are random and may hold the word of a tag
     * ("Armstrong Group"), so the test gives every other team such a name, with
     * an ampersand, and takes it back.
     */
    #[TestWith(['team'])]
    #[TestWith(['player'])]
    public function testTheTipsOfTheRatingLineHoldNoMarkup(string $page): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->beginTransaction();
        try {
            $entityManager->createQuery("UPDATE App\\Entity\\TeamEntity t SET t.name = CONCAT('Armstrong & Sons ', t.id) WHERE t.name <> 'League Team'")->execute();
            $tips = json_decode((string) $this->client->request('GET', $this->url($page))->filter('figure.rline')->attr('data-tips'), true, flags: \JSON_THROW_ON_ERROR);
        } finally {
            $entityManager->getConnection()->rollBack();
        }

        self::assertNotEmpty(array_filter($tips, static fn(string $tip): bool => str_contains($tip, ' Armstrong & Sons ')), 'a name stands as it is written');
        foreach ($tips as $tip) {
            self::assertSame(strip_tags($tip), $tip);
        }
    }

    /** On phones the columns go, so the line under the callsign says it. */
    public function testTheRosterNamesCountryAndLastVisitUnderTheCallsign(): void
    {
        $player = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => 'League Team'])->members->first();
        $player->lastLoginAt = new \DateTimeImmutable('-5 minutes');
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $rows = $this->client->request('GET', $this->url('team'))->filter('.roster tbody tr');

        self::assertGreaterThan(0, $rows->filter('.row-meta time')->count(), 'a time, not its markup as text');
        $rows->each(static function (Crawler $row): void {
            $cells = $row->filter('td.col-wide');
            $country = trim($cells->eq(0)->text());
            $seen = trim($cells->eq(1)->text());
            self::assertSame($country === '—' ? $seen : $country . ' · ' . $seen, trim($row->filter('th .row-meta')->text()));
        });
    }

    /** "Never" is no time: in the roster it stands back as every empty value. */
    public function testAMemberNeverSeenStandsBackInTheRoster(): void
    {
        $cells = $this->client->request('GET', $this->url('team'))->filter('.roster tbody tr td:last-child');
        $never = $cells->reduce(static fn(Crawler $cell): bool => trim($cell->text()) === 'Never');

        self::assertGreaterThan(0, $never->count(), 'a member never seen');
        self::assertCount($never->count(), $never->filter('.no-value'));
        self::assertCount($never->count(), $cells->filter('.no-value'), 'a time is no empty value');
    }

    private function url(string $page): string
    {
        if ($page === 'seasons') {
            return '/seasons';
        }
        if ($page === 'season') {
            // The one before: the running one has no matches on its first days.
            return '/seasons/' . Season::containing(new DateTimeImmutable())->previous()->slug();
        }

        $repository = static::getContainer()->get($page === 'team' ? TeamRepository::class : UserRepository::class);

        return $page === 'team'
            ? sprintf('/teams/%d/show', $repository->findOneBy(['name' => 'League Team'])->id)
            : sprintf('/users/%d/show', $repository->findOneBy(['username' => 'ts'])->id);
    }
}
