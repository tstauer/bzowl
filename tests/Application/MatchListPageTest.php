<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Dto\MatchResultViewData;
use App\Dto\MatchSearch;
use App\Dto\MatchViewData;
use App\Dto\PaginationViewData;
use App\Dto\ParticipantViewData;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use App\Repository\UserRepository;
use App\Service\MatchService;
use DateInterval;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * The match list is paginated (newest first); the shared pagination contract
 * comes from PaginatedListPageTestTrait.
 *
 * Every match is one row group of a single table: a date row, then one row per
 * team by place, with the numbers in their own columns (score, rating after,
 * change). The template tests render synthetic view data, so any number of
 * teams, shared places, draws, and single results are covered without
 * depending on fixture content.
 */
final class MatchListPageTest extends WebTestCase
{
    use PaginatedListPageTestTrait;

    private const string DATE_LINKS = 'table.match-table th[scope="rowgroup"] a[href$="/show"]';

    protected static function listPath(): string
    {
        return '/matches';
    }

    protected static function itemsName(): string
    {
        return 'Matches';
    }

    protected static function pagerLabel(): string
    {
        return 'Match pages';
    }

    protected static function perPage(): int
    {
        return MatchService::LIST_PAGE_SIZE;
    }

    protected static function itemSelector(): string
    {
        return self::DATE_LINKS;
    }

    protected function expectedTotal(): int
    {
        // Every fixture match has results, so all of them are listed.
        return static::getContainer()->get(MatchRepository::class)->count([]);
    }

    public function testFixturesFillSeveralPages(): void
    {
        static::bootKernel();

        // The demo history is league-sized, so pagination is always exercised.
        self::assertGreaterThan(2 * MatchService::LIST_PAGE_SIZE, $this->expectedTotal());
    }

    public function testPagesAreNewestFirstWithoutOverlap(): void
    {
        $client = static::createClient();

        $first = $this->listedMatches($client, 1);
        $second = $this->listedMatches($client, 2);

        self::assertSame([], array_intersect(array_keys($first), array_keys($second)));

        $timestamps = [...array_values($first), ...array_values($second)];
        $sorted = $timestamps;
        rsort($sorted);
        self::assertSame($sorted, $timestamps);
    }

    public function testListIsOneTableWithARowGroupPerMatch(): void
    {
        $crawler = $this->renderList([
            $this->match(1, [$this->teamResult(1, 'Alpha', 5, 1, true), $this->teamResult(2, 'Bravo', 3, 2, false)]),
            $this->match(2, [$this->teamResult(3, 'Charlie', 2, 1, true), $this->teamResult(4, 'Delta', 1, 2, false)]),
        ]);

        $table = $crawler->filter('table.match-table');
        self::assertCount(1, $table);
        self::assertSame('Matches, newest first', $table->filter('caption')->text());

        // Real column headers; the place column shows "#" and is named "Place".
        $headers = $table->filter('thead th[scope="col"]');
        self::assertSame(['# Place', 'Team', 'Score', 'Rating after', 'Change'], $headers->each(static fn(Crawler $th): string => $th->text()));
        self::assertSame('true', $headers->first()->filter('span')->first()->attr('aria-hidden'));
        self::assertCount(5, $table->filter('colgroup col'));

        // One row group per match, headed by a date row that spans every column.
        $groups = $table->filter('tbody');
        self::assertCount(2, $groups);
        $heading = $groups->first()->filter('tr')->first()->filter('th[scope="rowgroup"]');
        self::assertSame('5', $heading->attr('colspan'));
        self::assertSame('/matches/1/show', $heading->filter('a')->attr('href'));
        self::assertSame('2026-10-04T21:54:00+00:00', $heading->filter('a time')->attr('datetime'));

        // The table keeps its structure at every width: no row spans, no ARIA
        // roles, no stacked-card labels.
        self::assertCount(0, $table->filter('[rowspan], [role], [data-label], [headers]'));
    }

    public function testWinnerEnteredSecondIsListedFirstAndMarked(): void
    {
        $crawler = $this->renderList([
            $this->match(7, [$this->teamResult(1, 'Leffler-Stark', 3, 2, false), $this->teamResult(2, 'Treutel-Olson', 5, 1, true)]),
        ]);

        $rows = $this->teamRows($crawler);
        self::assertSame([['1', 'Treutel-Olson', '5'], ['2', 'Leffler-Stark', '3']], $this->placeTeamScore($rows));

        $winner = $rows->eq(0);
        self::assertSame('is-winner', $winner->attr('class'));
        self::assertSame(', winner', $winner->filter('.match-table__team .match-table__sr')->text());
        self::assertSame('/teams/2/show', $winner->filter('.match-table__team a')->attr('href'));
        // No stray whitespace inside the link (it would be underlined).
        self::assertSame('Treutel-Olson', $winner->filter('.match-table__team a')->text(null, false));

        $loser = $rows->eq(1);
        self::assertNull($loser->attr('class'));
        self::assertCount(0, $loser->filter('.match-table__sr'));
    }

    public function testDrawSharesFirstPlaceAndSaysSo(): void
    {
        $crawler = $this->renderList([
            $this->match(8, [$this->teamResult(1, 'Draw Team A', 5, 1, false), $this->teamResult(2, 'Draw Team B', 5, 1, false)], isDraw: true),
        ]);

        $rows = $this->teamRows($crawler);
        self::assertSame([['1', 'Draw Team A', '5'], ['1', 'Draw Team B', '5']], $this->placeTeamScore($rows));
        self::assertCount(0, $crawler->filter('.match-table .is-winner, .match-table__team .match-table__sr'));
        self::assertSame(['Draw'], $this->badges($crawler));
    }

    public function testThreeTeamsWithASharedWinAreMarkedAndNotRated(): void
    {
        $crawler = $this->renderList([
            $this->match(9, [
                $this->teamResult(1, 'Halvorson-Gulgowski', 2, 3, false),
                $this->teamResult(2, 'Corwin Ltd', 6, 1, true),
                $this->teamResult(3, 'Johnston-Hand', 6, 1, true),
            ]),
        ]);

        $rows = $this->teamRows($crawler);
        self::assertSame(
            [['1', 'Corwin Ltd', '6'], ['1', 'Johnston-Hand', '6'], ['3', 'Halvorson-Gulgowski', '2']],
            $this->placeTeamScore($rows),
        );
        self::assertCount(2, $crawler->filter('.match-table tr.is-winner'));
        self::assertSame(['Not rated'], $this->badges($crawler));
    }

    public function testFourTeamsKeepTiedPlaces(): void
    {
        $crawler = $this->renderList([
            $this->match(10, [
                $this->teamResult(1, 'Kub-Rempel', 0, 4, false),
                $this->teamResult(2, 'Runte-Fadel', 3, 2, false),
                $this->teamResult(3, 'Abbott, Dach and Marquardt', 5, 1, true),
                $this->teamResult(4, 'Koelpin-Batz', 3, 2, false),
            ]),
        ]);

        self::assertSame(['1', '2', '2', '4'], $this->teamRows($crawler)->each(
            static fn(Crawler $row): string => $row->filter('.match-table__place')->text(),
        ));
    }

    public function testSingleResultHasNoPlaceAndSaysWhy(): void
    {
        $crawler = $this->renderList([
            $this->match(11, [$this->teamResult(1, 'Leffler-Stark', 4, 1, false)]),
        ]);

        $rows = $this->teamRows($crawler);
        self::assertSame([['', 'Leffler-Stark', '4']], $this->placeTeamScore($rows));
        self::assertCount(0, $crawler->filter('.match-table .is-winner'));
        self::assertSame('Only one result recorded', $crawler->filter('.match-table__date-row .match-table__note')->text());
    }

    public function testFunMatchHasItsBadgeAndNoRating(): void
    {
        $crawler = $this->renderList([
            $this->match(12, [$this->teamResult(1, 'Fun Team A', 3, 1, true), $this->teamResult(2, 'Fun Team B', 1, 2, false)], type: MatchTypeEnum::FUN),
        ]);

        self::assertSame(['Fun match'], $this->badges($crawler));
        self::assertCount(0, $crawler->filter('.match-table tbody .rating-cell'));
        // The rating and change cells stay (the table keeps its columns), empty.
        self::assertSame([['', ''], ['', '']], $this->teamRows($crawler)->each(
            static fn(Crawler $row): array => [
                $row->filter('td.match-table__rating')->text(),
                $row->filter('td.match-table__change')->text(),
            ],
        ));
    }

    public function testRatedMatchShowsTheRatingAfterAndItsChangeInTheirOwnCells(): void
    {
        $crawler = $this->renderList([
            $this->match(13, [
                $this->teamResult(1, 'Treutel-Olson', 5, 1, true, oldRating: 1246, newRating: 1260),
                $this->teamResult(2, 'Leffler-Stark', 3, 2, false, oldRating: 1258, newRating: 1244),
            ]),
            $this->match(14, [
                $this->teamResult(3, 'Draw Team A', 5, 1, false, oldRating: 1200, newRating: 1200),
                $this->teamResult(4, 'Draw Team B', 5, 1, false, oldRating: 1200, newRating: 1200),
            ], isDraw: true),
        ]);

        // Both cells carry the direction, so a theme can style either one.
        $cells = $this->teamRows($crawler)->each(static fn(Crawler $row): array => [
            $row->filter('td.match-table__rating .rating-cell')->attr('class'),
            $row->filter('td.match-table__rating .rating .rank')->attr('data-rank'),
            $row->filter('td.match-table__rating')->text(),
            $row->filter('td.match-table__change .rating-cell')->attr('class'),
            $row->filter('td.match-table__change')->text(),
        ]);
        self::assertSame([
            ['rating-cell rating-cell--up', '1200', '1260', 'rating-cell rating-cell--up', '+14'],
            ['rating-cell rating-cell--down', '1200', '1244', 'rating-cell rating-cell--down', '−14'],
            ['rating-cell rating-cell--zero', '1200', '1200', 'rating-cell rating-cell--zero', '±0'],
            ['rating-cell rating-cell--zero', '1200', '1200', 'rating-cell rating-cell--zero', '±0'],
        ], $cells);
        self::assertCount(4, $crawler->filter('td.match-table__change .rating-change'));
        self::assertCount(0, $crawler->filter('td.match-table__rating .rating-change, td.match-table__change .rating'));
    }

    /** docs/design/daylight.md "Sides without a league team". */
    public function testASideWithoutATeamShowsItsColourAndNoLink(): void
    {
        $rows = $this->teamRows($this->renderList([
            $this->match(22, [$this->colourResult('red', 8, 1, true), $this->teamResult(2, 'Bravo', 4, 2, false)]),
        ]));

        $red = $rows->eq(0);
        $this->assertSame('Red, winner', $red->filter('.match-table__team')->text());
        $this->assertCount(0, $red->filter('a'));
        $this->assertSame('red', $red->filter('.side-colour .team-dot[aria-hidden="true"]')->attr('data-color'));
        $this->assertNull($red->attr('data-team-id'));
        $this->assertSame('/teams/2/show', $rows->eq(1)->filter('a')->attr('href'));
    }

    /** Old colors were typed by hand. */
    public function testAnOldColourIsEscaped(): void
    {
        $cell = $this->teamRows($this->renderList([
            $this->match(22, [$this->colourResult('"><b>x', 8, 1, true), $this->teamResult(2, 'Bravo', 4, 2, false)]),
        ]))->eq(0)->filter('.match-table__team');

        $this->assertSame('"><b>x, winner', $cell->text());
        $this->assertCount(0, $cell->filter('b'));
    }

    public function testATeamAgainstAColourSaysWhoWasRated(): void
    {
        $players = [new ParticipantViewData(7, 'candido', 1200, 1225)];
        $unrated = [new ParticipantViewData(7, 'candido')];

        $list = fn (array $results, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL): array => $this->badges($this->renderList([$this->match(22, $results, type: $type)]));

        $this->assertSame(['Only players rated'], $list([$this->colourResult('red', 8, 1, true, $players), $this->teamResult(2, 'Bravo', 4, 2, false)]));
        $this->assertSame(['Not rated'], $list([$this->colourResult('red', 8, 1, true, $unrated), $this->teamResult(2, 'Bravo', 4, 2, false)]));
        $this->assertSame(['Not rated'], $list([$this->colourResult('red', 8, 1, true), $this->teamResult(2, 'Bravo', 4, 2, false), $this->teamResult(3, 'Charlie', 1, 3, false)]));
        $this->assertSame(['Fun match'], $list([$this->colourResult('red', 8, 1, true), $this->colourResult('green', 4, 2, false)], MatchTypeEnum::FUN));
    }

    public function testNegativeScoreUsesARealMinusSign(): void
    {
        $crawler = $this->renderList([
            $this->match(15, [$this->teamResult(1, 'Alpha', 1, 1, true), $this->teamResult(2, 'Bravo', -2, 2, false)]),
        ]);

        self::assertSame('−2', $this->teamRows($crawler)->eq(1)->filter('.match-table__score')->text());
    }

    public function testHeadingAndIntroComeBeforeTheTable(): void
    {
        $crawler = $this->renderList([
            $this->match(16, [$this->teamResult(1, 'Alpha', 1, 1, true), $this->teamResult(2, 'Bravo', 0, 2, false)]),
        ]);

        self::assertSame(['Matches'], $crawler->filter('h1')->each(static fn(Crawler $h): string => $h->text()));
        self::assertSame('Newest first. Each match lists its teams by place.', $crawler->filter('.match-list-intro')->text());
    }

    public function testEmptyListSaysSoWithoutTableIntroOrPager(): void
    {
        $crawler = $this->renderList([]);

        self::assertSame('Matches', $crawler->filter('h1')->text());
        self::assertStringContainsString('No matches yet.', $crawler->filter('#content')->text());
        self::assertCount(0, $crawler->filter('table, .match-list-intro, nav.pagination'));
    }

    /** Deleting the last match still says so (design/daylight "Matches: a notice after deleting a match"). */
    public function testTheNoticeAfterDeletingTheLastMatchStillShows(): void
    {
        $hint = ['_hash' => 'h', 'at' => '1', 'by' => '1', 'deleted' => '7', 'played' => '1', 'rated' => '0'];

        $crawler = $this->renderList([], $hint);

        self::assertCount(1, $crawler->filter('turbo-frame#match-deleted[role="status"]'));
        self::assertStringContainsString('No matches yet.', $crawler->filter('#content')->text());
    }

    /**
     * @return array<string, string> match show URL => the listed moment (UTC, ISO 8601), in list order
     */
    private function listedMatches(KernelBrowser $client, int $page): array
    {
        $crawler = $client->request('GET', '/matches?page=' . $page);
        self::assertResponseIsSuccessful();

        $matches = [];
        $crawler->filter(self::DATE_LINKS)->each(
            static function ($link) use (&$matches): void {
                // All in UTC with the same offset, so string order is time order.
                $matches[$link->attr('href')] = $link->filter('time')->attr('datetime');
            },
        );

        return $matches;
    }

    /**
     * @param list<MatchViewData> $matches
     * @param array<string, string>|null $deletedHint the hint after a deletion, for admin1
     */
    private function renderList(array $matches, ?array $deletedHint = null): Crawler
    {
        static::bootKernel();
        $container = static::getContainer();
        if ($deletedHint !== null) {
            // The frame is only for a logged-in viewer.
            $user = $container->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
            $container->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        }

        // The base layout's menu macro reads app.request – give it a request like the real route does.
        $request = Request::create('/matches');
        $request->attributes->set('_route', 'app_match_list');
        $request->attributes->set('_route_params', []);
        $container->get('request_stack')->push($request);

        $html = $container->get('twig')->render('pages/match/list.html.twig', [
            'matches' => $matches,
            'pagination' => new PaginationViewData(1, MatchService::LIST_PAGE_SIZE, count($matches)),
            'canCreateMatch' => false,
            'deletedFrameId' => 'match-deleted',
            'deletedHint' => $deletedHint,
            'search' => new MatchSearch(),
            'maps' => [],
            'years' => [],
            'months' => [],
        ]);

        return new Crawler($html);
    }

    /**
     * @param list<MatchResultViewData> $results in the order they were entered
     */
    private function match(int $id, array $results, bool $isDraw = false, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL): MatchViewData
    {
        return new MatchViewData(
            $id,
            new DateTimeImmutable('2026-10-04 21:54:00 UTC'),
            new DateInterval('PT30M'),
            $results,
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-10-04 22:30:00 UTC'),
            winners: array_values(array_filter($results, static fn(MatchResultViewData $r): bool => $r->isWinner)),
            isDraw: $isDraw,
            type: $type,
        );
    }

    private function teamResult(
        int $teamId,
        string $teamName,
        int $score,
        int $rank,
        bool $isWinner,
        ?int $oldRating = null,
        ?int $newRating = null,
    ): MatchResultViewData {
        return new MatchResultViewData($teamId, $teamName, $score, null, [], $rank, $isWinner, $oldRating, $newRating);
    }

    /** @param list<ParticipantViewData> $participants */
    private function colourResult(string $color, int $score, int $rank, bool $isWinner, array $participants = []): MatchResultViewData
    {
        return new MatchResultViewData(null, ucfirst($color), $score, $color, $participants, $rank, $isWinner);
    }

    /** The team rows of every match, without the date rows. */
    private function teamRows(Crawler $crawler): Crawler
    {
        return $crawler->filter('table.match-table tbody tr:not(.match-table__date-row)');
    }

    /**
     * @return list<array{string, string, string}> place, team name, score per row
     */
    private function placeTeamScore(Crawler $rows): array
    {
        return $rows->each(static fn(Crawler $row): array => [
            $row->filter('.match-table__place')->text(),
            $row->filter('.match-table__team a')->text(),
            $row->filter('.match-table__score')->text(),
        ]);
    }

    /**
     * @return list<string> the labels beside the date, in order
     */
    private function badges(Crawler $crawler): array
    {
        return $crawler->filter('.match-table__date-row .badge')->each(static fn(Crawler $badge): string => $badge->text());
    }
}
