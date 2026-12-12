<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Repository\TeamRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Sorting the match list on the team page (templates/components/sort_headings.html.twig).
 * The line above the list names the order it shows. The page also carries
 * everything the script needs to show a new order at the tap
 * (assets/controllers/sortable_list_controller.js): for each order its link,
 * its line, what screen readers hear once it is in, and the order a tap on
 * each heading asks for next. Without JavaScript the headings stay links.
 */
final class TeamMatchSortPageTest extends WebTestCase
{
    private const NUMBER_LINE = 'Numbers count up as matches are entered, so a match entered late shows up %s, with the date it was played.';
    private const PLAYED_LINE = 'Numbers count up as matches are entered; sort by number to see what was entered last.';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lines(): iterable
    {
        yield 'newest entry first' => ['no-desc', 'Newest entry first. ' . sprintf(self::NUMBER_LINE, 'on top')];
        yield 'oldest entry first' => ['no-asc', 'Oldest entry first. ' . sprintf(self::NUMBER_LINE, 'at the end')];
        yield 'most recently played first' => ['played-desc', 'Most recently played first. ' . self::PLAYED_LINE];
        yield 'earliest played first' => ['played-asc', 'Earliest played first. ' . self::PLAYED_LINE];
    }

    #[DataProvider('lines')]
    public function testTheLineAboveTheListNamesTheOrder(string $sort, string $line): void
    {
        $crawler = $this->teamPage($sort);

        self::assertSame($line, $this->text($crawler->filter('turbo-frame#team-matches caption')));
    }

    public function testAnUnknownOrderShowsNewestEntryFirst(): void
    {
        $crawler = $this->teamPage('sideways');

        self::assertStringStartsWith('Newest entry first.', $this->text($crawler->filter('turbo-frame#team-matches caption')));
    }

    public function testTheScriptGetsEveryOrderWithItsLinkLineAndAnnouncement(): void
    {
        $orders = $this->orders($this->teamPage());
        $show = '/teams/' . $this->captainTeam()->id . '/show';

        self::assertSame(['no-desc', 'no-asc', 'played-desc', 'played-asc'], array_keys($orders));
        self::assertSame([
            'url' => $show . '?sort=played-desc',
            'column' => 'played',
            'ariaSort' => 'descending',
            'arrow' => ' ↓',
            'lead' => 'Most recently played first.',
            'line' => self::PLAYED_LINE,
            'status' => 'Sorted: most recently played first.',
            'next' => ['no' => 'no-desc', 'played' => 'played-asc'],
        ], $orders['played-desc']);
        self::assertSame([
            'Sorted: newest entry first.',
            'Sorted: oldest entry first.',
            'Sorted: most recently played first.',
            'Sorted: earliest played first.',
        ], array_column($orders, 'status'));
        self::assertSame(['descending', 'ascending', 'descending', 'ascending'], array_column($orders, 'ariaSort'));
        self::assertSame([' ↓', ' ↑', ' ↓', ' ↑'], array_column($orders, 'arrow'));
        foreach ($orders as $sort => $order) {
            self::assertSame($show . '?sort=' . $sort, $order['url']);
            self::assertSame($this->text($this->teamPage($sort)->filter('turbo-frame#team-matches caption')), $order['lead'] . ' ' . $order['line']);
        }
    }

    public function testATapOnTheSortedHeadingTurnsTheOrderRoundAndTheOtherStartsNewestFirst(): void
    {
        $orders = $this->orders($this->teamPage());

        self::assertSame(['no' => 'no-asc', 'played' => 'played-desc'], $orders['no-desc']['next']);
        self::assertSame(['no' => 'no-desc', 'played' => 'played-desc'], $orders['no-asc']['next']);
        self::assertSame(['no' => 'no-desc', 'played' => 'played-asc'], $orders['played-desc']['next']);
        self::assertSame(['no' => 'no-desc', 'played' => 'played-desc'], $orders['played-asc']['next']);
    }

    public function testTheMapIsTheSameWhateverTheOrderShown(): void
    {
        // The map sits outside the frame, which is all a tap reloads.
        self::assertSame($this->orders($this->teamPage('no-desc')), $this->orders($this->teamPage('played-asc')));
        self::assertCount(0, $this->teamPage()->filter('turbo-frame#team-matches [data-sortable-list-orders-value]'));
    }

    public function testTheListCarriesWhatTheScriptReads(): void
    {
        $crawler = $this->teamPage('played-desc');
        $frame = $crawler->filter('turbo-frame#team-matches');

        self::assertSame('played-desc', $frame->filter('table[data-sortable-list-target="list"]')->attr('data-order'));
        self::assertSame(['no', 'played'], $frame->filter('th[data-sortable-list-target="heading"]')->each(
            static fn (Crawler $th): ?string => $th->attr('data-column'),
        ));
        self::assertSame(['sortable-list#sort', 'sortable-list#sort'], $frame->filter('th[data-column] a')->each(
            static fn (Crawler $a): ?string => $a->attr('data-action'),
        ));
        self::assertCount(1, $frame->filter('[data-sortable-list-target="arrow"]'));
        self::assertCount(1, $frame->filter('th[data-column="played"] [data-sortable-list-target="arrow"]'));
        self::assertSame('Most recently played first.', $frame->filter('caption > strong[data-sortable-list-target="lead"]')->text());
        self::assertSame(self::PLAYED_LINE, $frame->filter('caption > span[data-sortable-list-target="line"]')->text());
        $actions = (string) $frame->attr('data-action');
        foreach (['requested', 'rendering', 'loaded', 'failed', 'missing'] as $method) {
            self::assertStringContainsString('->sortable-list#' . $method, $actions);
        }
        self::assertSame('spinner', $crawler->filter('[data-controller~="sortable-list"]')->attr('data-sortable-list-spinner-class'));
    }

    public function testTheStatusLineIsEmptyAndOutsideTheFrame(): void
    {
        $crawler = $this->teamPage();

        // Outside the frame, so it survives the frame's reload and is heard once.
        $status = $crawler->filter('[data-controller~="sortable-list"] > [role="status"]');
        self::assertCount(1, $status);
        self::assertSame('', $status->text());
        self::assertSame('visually-hidden', $status->attr('class'));
        self::assertCount(0, $crawler->filter('turbo-frame#team-matches [role="status"]'));
    }

    public function testWithoutJavaScriptTheHeadingsAreLinksToTheNextOrder(): void
    {
        $crawler = $this->teamPage('played-desc');
        $show = '/teams/' . $this->captainTeam()->id . '/show';
        $heading = static fn (string $column): Crawler => $crawler->filter('turbo-frame#team-matches th[data-column="' . $column . '"]');

        self::assertSame('descending', $heading('played')->attr('aria-sort'));
        self::assertNull($heading('no')->attr('aria-sort'));
        self::assertSame($show . '?sort=played-asc', $heading('played')->filter('a')->attr('href'));
        self::assertSame($show . '?sort=no-desc', $heading('no')->filter('a')->attr('href'));
        self::assertSame('Played ↓', $this->text($heading('played')));
        self::assertSame('No.', $this->text($heading('no')));
    }

    /**
     * DemoDataStory names one team of the random league "League Team", so the
     * end-to-end tests of paging and sorting always find a team with page links
     * (tests/e2e/team_sort.spec.ts).
     */
    public function testTheFixtureLeagueTeamHasMatchesForSeveralPages(): void
    {
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => 'League Team']);
        self::assertInstanceOf(TeamEntity::class, $team, 'Fixture team "League Team".');

        $crawler = $this->client->request('GET', '/teams/' . $team->id . '/show');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('nav[aria-label="Pages of matches"]'));
    }

    private function teamPage(?string $sort = null): Crawler
    {
        $url = '/teams/' . $this->captainTeam()->id . '/show' . ($sort === null ? '' : '?sort=' . $sort);
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * DemoDataStory: Captain Team's late entry is the newest entry but one of
     * its earliest matches played, so the two orders differ.
     */
    private function captainTeam(): TeamEntity
    {
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => 'Captain Team']);
        self::assertInstanceOf(TeamEntity::class, $team, 'Fixture team "Captain Team".');

        return $team;
    }

    /**
     * @return array<string, array{url: string, column: string, ariaSort: string, arrow: string, line: string, status: string, next: array<string, string>}>
     */
    private function orders(Crawler $crawler): array
    {
        $list = $crawler->filter('[data-controller~="sortable-list"]');
        self::assertCount(1, $list);

        return json_decode((string) $list->attr('data-sortable-list-orders-value'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function text(Crawler $node): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $node->text()));
    }
}
