<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Dto\ParticipantViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use App\Service\ListPaginator;
use App\Service\MatchService;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * Match detail page: summary card (winner · when · duration) + results table.
 *
 * The HTTP tests run against a real match from the test database; the template tests
 * render synthetic view data so that n >= 3, shared wins, and draws are covered without
 * depending on fixture content.
 */
class MatchShowPageTest extends WebTestCase
{
    public function testShowPageRendersTitleSummaryAndRankedResults(): void
    {
        $client = static::createClient();
        $match = $this->anyMatchWithResults();
        $expectedRows = count($match->results);
        $topScore = max(array_map(static fn(MatchResultEntity $r): int => $r->score, $match->results->toArray()));

        $crawler = $client->request('GET', sprintf('/matches/%d/show', $match->id));

        $this->assertResponseIsSuccessful();

        // Exactly one h1 – accessibility heading hierarchy starts at the top.
        $this->assertCount(1, $crawler->filter('h1'));
        $this->assertSame(sprintf('Match #%d', $match->id), trim($crawler->filter('nav.breadcrumb [aria-current="page"]')->text()));
        $this->assertMatchesRegularExpression('/^(Official|Fun) match · .+ UTC · .+$/u', trim($crawler->filter('.match-head__eyebrow')->text()));

        // The old "Match Information" card is gone; the summary card carries when + duration.
        $this->assertStringNotContainsString('Match Information', (string) $client->getResponse()->getContent());
        $this->assertCount(1, $crawler->filter('section.match-summary'));
        $factLabels = $crawler->filter('.match-summary__fact dt')->each(static fn(Crawler $dt): string => trim($dt->text()));
        $this->assertSame(['When', 'Duration'], $factLabels);

        // Times stay in UTC on purpose (players are spread across time zones).
        $time = $crawler->filter('.match-summary__fact time')->first();
        $this->assertSame($match->timestamp->setTimezone(new DateTimeZone('UTC'))->format('c'), $time->attr('datetime'));
        $this->assertStringEndsWith('UTC', trim($time->filter('small')->text()));

        // The "Last edited" footnote appears exactly when the match knows its editor,
        // and lives below the results card, not inside the summary facts.
        $note = $crawler->filter('.match-note');
        $this->assertCount(0, $crawler->filter('.match-summary .match-note'));
        $editor = $match->getLastModifiedBy();
        if ($editor === null) {
            $this->assertCount(0, $note);
        } else {
            $this->assertCount(1, $note);
            $this->assertStringStartsWith('Last edited by', trim($note->text()));
            $editorLink = $note->filter('a');
            $this->assertSame((string) $editor->username, trim($editorLink->text()));
            $this->assertSame(sprintf('/users/%d/show', $editor->id), $editorLink->attr('href'));
            $editedAt = $match->getLastModifiedAt();
            $this->assertNotNull($editedAt);
            $this->assertSame(
                $editedAt->setTimezone(new DateTimeZone('UTC'))->format('c'),
                $note->filter('time')->attr('datetime'),
            );
        }

        // Results table: flush in the card, one row per team, sorted by rank.
        $this->assertCount(1, $crawler->filter('.card__body--flush > table.match-results'));
        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertCount($expectedRows, $rows);
        $ranks = $rows->each(static fn(Crawler $tr): int => (int) trim($tr->filter('.match-results__rank')->text()));
        $this->assertSame(1, $ranks[0]);
        $sorted = $ranks;
        sort($sorted);
        $this->assertSame($sorted, $ranks, 'rows must be ordered by rank');

        // Every rank-1 row is the winner row, and its score is the top score.
        foreach ($rows as $i => $tr) {
            $row = new Crawler($tr);
            $isWinnerRow = str_contains((string) $row->attr('class'), 'is-winner');
            if ($ranks[$i] === 1) {
                $this->assertSame($this->formatScore($topScore), trim($row->filter('.match-results__score')->text()));
            } else {
                $this->assertFalse($isWinnerRow, 'only rank-1 rows may be marked as winner');
            }
        }

        // Mobile stacking labels come from translations, not hardcoded English.
        // The Rating column only exists where ratings can exist — unrated (fun)
        // matches omit it entirely, so the expected labels depend on the fixture.
        $expectedLabels = ['Rank', 'Team', 'Score'];
        if ($match->type->isRated()) {
            $expectedLabels[] = 'Rating';
        }
        $expectedLabels[] = 'Color';
        $expectedLabels[] = 'Players';
        $this->assertSame(
            $expectedLabels,
            $rows->first()->filter('td')->each(static fn(Crawler $td): string => (string) $td->attr('data-label')),
        );
    }

    public function testDeletePageStillIncludesTheMatchPartialWithoutErrors(): void
    {
        $client = static::createClient();
        $match = $this->anyMatchWithResults();

        $client->request('GET', sprintf('/matches/%d/delete', $match->id));

        // Anonymous users are redirected (or denied) – but never a 500 from the shared partial.
        $this->assertLessThan(500, $client->getResponse()->getStatusCode());
    }

    public function testBreadcrumbLeadsBackToTheMatchList(): void
    {
        $crawler = $this->renderShow($this->twoTeamMatch());

        $link = $crawler->filter('nav.breadcrumb a');
        $this->assertCount(1, $link);
        $this->assertSame('/matches', $link->attr('href'));
        $this->assertSame('Matches', trim($link->text()));
        $this->assertSame('Match #20', trim($crawler->filter('nav.breadcrumb [aria-current="page"]')->text()));
    }

    public function testManagersGetEditAsPrimaryActionAndDeleteBesideTheTitle(): void
    {
        $crawler = $this->renderShow($this->twoTeamMatch(), canManage: true);

        $actions = $crawler->filter('header.match-head.has-page-actions > .page-actions');
        $this->assertCount(1, $actions);
        $this->assertSame(['Edit'], $actions->filter('.btn--primary')->each(static fn(Crawler $a): string => trim($a->text())));
        $delete = $actions->filter('a.btn--danger');
        $this->assertSame('Delete', trim($delete->text()));
        $this->assertSame('/matches/20/delete', $delete->attr('href'));
        $this->assertSame('true', $delete->filter('svg')->attr('aria-hidden'), 'the trash icon is decorative');
    }

    public function testVisitorsSeeNoActions(): void
    {
        $crawler = $this->renderShow($this->twoTeamMatch());

        $this->assertCount(0, $crawler->filter('.page-actions, .has-page-actions'));
    }

    public function testTwoTeamsShowWinnerWithPlayersAndRealMinusSign(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            20,
            new DateTimeImmutable('2026-07-15 17:01:38', new DateTimeZone('Europe/Berlin')),
            new DateInterval('PT21M'),
            [
                $this->teamResult(9, 'Howe-Ernser', -6, 'red', rank: 2, isWinner: false),
                $this->teamResult(1, 'Fay PLC', 1, 'green', rank: 1, isWinner: true, players: ['samson64', 'fconroy']),
            ],
            winners: [$this->teamResult(1, 'Fay PLC', 1, 'green', rank: 1, isWinner: true, players: ['samson64', 'fconroy'])],
        ));

        // Title and h1 list the teams in rank order (winner first).
        $this->assertSame('Fay PLC vs Howe-Ernser', trim($crawler->filter('title')->text()));
        $this->assertSame('Fay PLC vs Howe-Ernser', preg_replace('/\s+/', ' ', trim($crawler->filter('h1')->text())));
        // Type · date and time (UTC) · duration; the number lives in the breadcrumb.
        $this->assertSame('Official match · Jul 15, 2026, 15:01 UTC · 21 minutes', trim($crawler->filter('.match-head__eyebrow')->text()));

        $this->assertSame('Winner', trim($crawler->filter('.match-summary__label')->text()));
        $this->assertSame('Fay PLC', trim($crawler->filter('.match-summary__name')->text()));
        $this->assertSame('green', $crawler->filter('.match-summary__name .team-dot')->attr('data-color'));
        $this->assertSame('samson64, fconroy', preg_replace('/\s+/', ' ', trim($crawler->filter('.match-summary__players')->text())));
        $this->assertSame('1:−6', trim($crawler->filter('.match-summary__score-value')->text()));
        $this->assertSame('1', trim($crawler->filter('.match-summary__score-value .is-lead')->text()));

        // Local time zone of the value is irrelevant – output is normalised to UTC.
        $time = $crawler->filter('.match-summary__fact time');
        $this->assertSame('2026-07-15T15:01:38+00:00', $time->attr('datetime'));
        $this->assertSame('15:01 UTC', trim($time->filter('small')->text()));
        $this->assertSame('21 minutes', trim($crawler->filter('.match-summary__fact dd')->last()->text()));

        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(['Fay PLC', 'Howe-Ernser'], $rows->each(static fn(Crawler $tr): string => trim($tr->filter('td')->eq(1)->text())));
        $this->assertSame(['1', '−6'], $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.match-results__score')->text())));
        $this->assertSame(['is-winner', ''], $rows->each(static fn(Crawler $tr): string => (string) $tr->attr('class')));
    }

    public function testFourTeamsWithSharedFirstPlaceFallBackToMatchNumberTitle(): void
    {
        $bravo = $this->teamResult(2, 'Bravo', 1, 'red', rank: 1, isWinner: true);
        $delta = $this->teamResult(4, 'Delta', 1, 'purple', rank: 1, isWinner: true);
        $crawler = $this->renderShow(new MatchViewData(
            99,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT1H5M'),
            [
                $this->teamResult(1, 'Alpha', -2, 'blue', rank: 3, isWinner: false),
                $bravo,
                $this->teamResult(3, 'Charlie', -6, null, rank: 4, isWinner: false),
                $delta,
            ],
            winners: [$bravo, $delta],
        ));

        $this->assertSame('Match #99', trim($crawler->filter('title')->text()));
        $this->assertSame('Match #99', trim($crawler->filter('h1')->text()));
        $this->assertSame('4 teams · Official match · Jul 15, 2026, 17:01 UTC · 1h 5m', trim($crawler->filter('.match-head__eyebrow')->text()));

        $this->assertSame('Winners (shared)', trim($crawler->filter('.match-summary__label')->text()));
        $this->assertSame('Bravo & Delta', preg_replace('/\s+/', ' ', trim($crawler->filter('.match-summary__name')->text())));
        $this->assertCount(0, $crawler->filter('.match-summary__players'), 'no player line when the win is shared');
        $this->assertSame('1:1:−2:−6', trim($crawler->filter('.match-summary__score-value')->text()));
        $this->assertCount(2, $crawler->filter('.match-summary__score-value .is-lead'));
        $this->assertSame('1h 5m', trim($crawler->filter('.match-summary__fact dd')->last()->text()));

        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(['1', '1', '3', '4'], $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.match-results__rank')->text())));
        $this->assertSame(['Bravo', 'Delta', 'Alpha', 'Charlie'], $rows->each(static fn(Crawler $tr): string => trim($tr->filter('td')->eq(1)->text())));
        $this->assertCount(2, $crawler->filter('table.match-results tbody tr.is-winner'));
        // Missing colour renders a dash, no dot.
        $this->assertSame('—', trim($rows->last()->filter('.match-results__color')->text()));
        $this->assertCount(0, $rows->last()->filter('.team-dot'));
    }

    public function testDrawHasNoWinnerAndNoHighlightedRows(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            100,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT1M'),
            [
                $this->teamResult(1, 'Alpha', 2, 'green', rank: 1, isWinner: false),
                $this->teamResult(2, 'Bravo', 2, 'red', rank: 1, isWinner: false),
                $this->teamResult(3, 'Charlie', 2, 'rogue', rank: 1, isWinner: false),
            ],
            winners: [],
            isDraw: true,
        ));

        $this->assertSame('Alpha vs Bravo vs Charlie', preg_replace('/\s+/', ' ', trim($crawler->filter('h1')->text())));
        $this->assertCount(1, $crawler->filter('.match-summary__winner--draw'));
        $this->assertSame('Draw', trim($crawler->filter('.match-summary__label')->text()));
        $this->assertSame('Scores level', trim($crawler->filter('.match-summary__name')->text()));
        $this->assertCount(0, $crawler->filter('.match-summary__score-value .is-lead'));
        $this->assertSame('1 minute', trim($crawler->filter('.match-summary__fact dd')->last()->text()));
        $this->assertCount(0, $crawler->filter('table.match-results tbody tr.is-winner'));
    }

    public function testLastEditedFootnoteRendersLinkedNameAndUtcTime(): void
    {
        $winner = $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true);
        $crawler = $this->renderShow(new MatchViewData(
            21,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT20M'),
            [
                $winner,
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            winners: [$winner],
            lastModifiedBy: new ParticipantViewData(7, 'referee'),
            lastModifiedAt: new DateTimeImmutable('2026-07-16 10:30:00', new DateTimeZone('Europe/Berlin')),
        ));

        $note = $crawler->filter('.match-note');
        $this->assertCount(1, $note);
        $noteText = preg_replace('/\s+/', ' ', trim($note->text()));
        $this->assertStringStartsWith('Last edited by referee', $noteText);

        $link = $note->filter('a');
        $this->assertSame('referee', trim($link->text()));
        $this->assertSame('/users/7/show', $link->attr('href'));

        // Local time zone of the value is irrelevant – output is normalised to UTC,
        // rendered in the compact (medium) date format of a footnote.
        $time = $note->filter('time');
        $this->assertSame('2026-07-16T08:30:00+00:00', $time->attr('datetime'));
        $timeText = preg_replace('/\s+/', ' ', trim($time->text()));
        $this->assertStringContainsString('Jul 16, 2026', $timeText);
        $this->assertStringEndsWith('08:30 UTC', $timeText);
    }

    public function testLastEditedFootnoteIsHiddenForMatchesWithoutEditor(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            22,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT20M'),
            [
                $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true),
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
        ));

        $this->assertCount(0, $crawler->filter('.match-note'));
        $this->assertStringNotContainsString('Last edited', $crawler->text());
    }

    public function testMatchWithoutResultsShowsFactsAndEmptyState(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            5,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [],
        ));

        $this->assertSame('Match #5', trim($crawler->filter('h1')->text()));
        $this->assertCount(1, $crawler->filter('.match-summary--facts-only'));
        $this->assertCount(0, $crawler->filter('.match-summary__winner'));
        $this->assertCount(0, $crawler->filter('table.match-results'));
        $this->assertSame('No results recorded for this match.', trim($crawler->filter('.card__body em')->text()));
    }

    public function testFunMatchIsFlaggedInTheSummaryCard(): void
    {
        $winner = $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true);
        $crawler = $this->renderShow(new MatchViewData(
            30,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $winner,
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            winners: [$winner],
            type: MatchTypeEnum::FUN,
        ));

        // The type badge is part of the match identity: it sits next to the
        // outcome label in the summary card, so "this didn't count toward
        // ratings" is read with the result, not buried in the table chrome.
        $label = $crawler->filter('.match-summary__label');
        $this->assertStringStartsWith('Winner', trim($label->text()));
        $badge = $label->filter('.badge');
        $this->assertCount(1, $badge);
        $this->assertSame('Fun match', trim($badge->text()));

        // One badge, one place — the results card header stays clean.
        $this->assertCount(0, $crawler->filter('.card__header .badge'));
        // The summary card keeps its exact two facts.
        $factLabels = $crawler->filter('.match-summary__fact dt')->each(static fn(Crawler $dt): string => trim($dt->text()));
        $this->assertSame(['When', 'Duration'], $factLabels);
    }

    public function testRatedMatchShowsAfterStateRatingWithSignedDelta(): void
    {
        $winner = $this->teamResult(1, 'Alpha', 7, 'red', rank: 1, isWinner: true, oldRating: 1200, newRating: 1225);
        $crawler = $this->renderShow(new MatchViewData(
            40,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $winner,
                $this->teamResult(2, 'Bravo', 2, 'blue', rank: 2, isWinner: false, oldRating: 1200, newRating: 1175),
            ],
            winners: [$winner],
        ));

        // The column sits after Score, headed by the shared "Rating" label.
        $this->assertSame('Rating', trim($crawler->filter('thead th.match-results__rating')->text()));

        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(
            ['1225', '1175'],
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-value')->text())),
        );
        // Explicit plus for gains, real minus for losses — no color dependence.
        $this->assertSame(
            ['+25 · from 1200', '−25 · from 1200'],
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-change')->text())),
        );
        // The stacked-card label travels with the cell; real movement is not muted.
        $this->assertSame('Rating', $rows->first()->filter('td.match-results__rating')->attr('data-label'));
        $this->assertCount(0, $crawler->filter('.rating-cell--zero'));
    }

    public function testZeroRatingChangeStaysExplicitButStepsBack(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            41,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 5, 'red', rank: 1, isWinner: false, oldRating: 1200, newRating: 1200),
                $this->teamResult(2, 'Bravo', 5, 'blue', rank: 1, isWinner: false, oldRating: 1200, newRating: 1200),
            ],
            winners: [],
            isDraw: true,
        ));

        // "Rated, nothing moved" stays visible (≠ unrated) but carries the zero muting.
        $zeroCells = $crawler->filter('.rating-cell--zero');
        $this->assertCount(2, $zeroCells);
        $this->assertSame(
            ['±0 · from 1200', '±0 · from 1200'],
            $zeroCells->each(static fn(Crawler $cell): string => trim($cell->filter('.rating-change')->text())),
        );
    }

    public function testDrawWithUnevenRatingsMovesInOppositeDirections(): void
    {
        // The case the whole design exists for: "Scores level" on the scoreline
        // while the favorite bleeds points to the underdog.
        $crawler = $this->renderShow(new MatchViewData(
            44,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 5, 'red', rank: 1, isWinner: false, oldRating: 1600, newRating: 1576),
                $this->teamResult(2, 'Bravo', 5, 'blue', rank: 1, isWinner: false, oldRating: 800, newRating: 824),
            ],
            winners: [],
            isDraw: true,
        ));

        $this->assertSame('Scores level', trim($crawler->filter('.match-summary__name')->text()));
        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(
            ['1576', '824'],
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-value')->text())),
        );
        $this->assertSame(
            ['−24 · from 1600', '+24 · from 800'],
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-change')->text())),
        );
        // Real movement in both directions — nothing muted here.
        $this->assertCount(0, $crawler->filter('.rating-cell--zero'));
    }

    public function testFunMatchOmitsTheRatingColumnEntirely(): void
    {
        $winner = $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true);
        $crawler = $this->renderShow(new MatchViewData(
            42,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $winner,
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            winners: [$winner],
            type: MatchTypeEnum::FUN,
        ));

        // Unrated matches render no column at all — the type badge in the card
        // header already explains why; a column of dashes would be noise.
        $this->assertCount(0, $crawler->filter('.match-results__col-rating'));
        $this->assertCount(0, $crawler->filter('th.match-results__rating'));
        $this->assertCount(0, $crawler->filter('td.match-results__rating'));
        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(
            ['Rank', 'Team', 'Score', 'Color', 'Players'],
            $rows->first()->filter('td')->each(static fn(Crawler $td): string => (string) $td->attr('data-label')),
        );
    }

    public function testRatedMatchWithoutRatingDataRendersDashes(): void
    {
        // Legacy rows: the match is rated, but old/newRating were never recorded.
        $winner = $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true);
        $crawler = $this->renderShow(new MatchViewData(
            43,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $winner,
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            winners: [$winner],
        ));

        $cells = $crawler->filter('td.match-results__rating');
        $this->assertCount(2, $cells);
        $this->assertSame(['—', '—'], $cells->each(static fn(Crawler $td): string => trim($td->text())));
        $this->assertCount(0, $crawler->filter('.rating-cell'));
    }

    public function testOfficialMatchHasNoTypeBadge(): void
    {
        $winner = $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true);
        $crawler = $this->renderShow(new MatchViewData(
            31,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $winner,
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            winners: [$winner],
        ));

        // Official is the norm and adds no visual noise — no badge anywhere.
        $this->assertCount(0, $crawler->filter('.badge'));
        $this->assertStringNotContainsString('Fun match', $crawler->text());
    }

    private function anyMatchWithResults(): MatchEntity
    {
        foreach ((new ListPaginator())->paginate(static::getContainer()->get(MatchRepository::class)->createListQueryBuilder(), 1, MatchService::LIST_PAGE_SIZE, fetchJoinCollection: true)->items as $match) {
            if (count($match->results) >= 2) {
                return $match;
            }
        }

        $this->fail('The test database must contain at least one match with two or more results.');
    }

    private function renderShow(MatchViewData $match, bool $canManage = false): Crawler
    {
        static::bootKernel();
        $container = static::getContainer();

        // The base layout's menu macro reads app.request – give it a request like the real route does.
        $request = Request::create(sprintf('/matches/%d/show', $match->id));
        $request->attributes->set('_route', 'app_match_show');
        $request->attributes->set('_route_params', ['id' => $match->id]);
        $container->get('request_stack')->push($request);

        $html = $container->get('twig')->render('pages/match/show.html.twig', [
            'match' => $match,
            'canEdit' => $canManage,
            'canDelete' => $canManage,
        ]);

        return new Crawler($html);
    }

    private function twoTeamMatch(): MatchViewData
    {
        $winner = $this->teamResult(1, 'Fay PLC', 1, 'green', rank: 1, isWinner: true);

        return new MatchViewData(
            20,
            new DateTimeImmutable('2026-07-15 17:01:38', new DateTimeZone('Europe/Berlin')),
            new DateInterval('PT21M'),
            [$this->teamResult(9, 'Howe-Ernser', 0, 'red', rank: 2, isWinner: false), $winner],
            winners: [$winner],
        );
    }

    /** @param list<string> $players */
    private function teamResult(
        int $teamId,
        string $teamName,
        int $score,
        ?string $color,
        int $rank,
        bool $isWinner,
        array $players = [],
        ?int $oldRating = null,
        ?int $newRating = null,
    ): MatchResultViewData {
        $participants = [];
        foreach ($players as $i => $name) {
            $participants[] = new ParticipantViewData($teamId * 100 + $i, $name);
        }

        return new MatchResultViewData($teamId, $teamName, $score, $color, $participants, $rank, $isWinner, $oldRating, $newRating);
    }

    private function formatScore(int $score): string
    {
        return $score < 0 ? '−' . abs($score) : (string) $score;
    }
}
