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

        // The server writes UTC, labelled as such; the browser converts it for the viewer.
        $time = $crawler->filter('.match-summary__fact time')->first();
        $this->assertSame($match->timestamp->setTimezone(new DateTimeZone('UTC'))->format('c'), $time->attr('datetime'));
        $this->assertSame('when', $time->attr('data-controller'));
        $this->assertStringEndsWith(' UTC', trim($time->text()));

        // The footnote below the results card always says who entered the match;
        // it is not part of the summary facts.
        $this->assertCount(0, $crawler->filter('.match-summary .match-note'));
        $entry = $crawler->filter('.match-note')->first();
        $this->assertStringStartsWith('Entered by', trim($entry->text()));
        $entererLink = $entry->filter('a');
        $this->assertSame((string) $match->createdBy->username, trim($entererLink->text()));
        $this->assertSame(sprintf('/users/%d/show', $match->createdBy->id), $entererLink->attr('href'));
        $this->assertSame(
            $match->createdAt->setTimezone(new DateTimeZone('UTC'))->format('c'),
            $entry->filter('time')->attr('datetime'),
        );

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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        // The result as a sentence (design/daylight README "Match page: result,
        // players, entry"; MatchHeadlineTest has every case), the score on one line.
        $this->assertSame('Fay PLC beat Howe-Ernser 1–−6', trim($crawler->filter('title')->text()));
        $this->assertSame('Fay PLC beat Howe-Ernser 1–−6', preg_replace('/\s+/', ' ', trim($crawler->filter('h1')->text())));
        $this->assertSame('1–−6', $crawler->filter('h1 .nobr')->last()->text());
        // Type · date and time (UTC) · duration; the number lives in the breadcrumb.
        $this->assertSame('Official match · Wed, 15 Jul 2026, 15:01 UTC · 21 minutes', trim($crawler->filter('.match-head__eyebrow')->text()));

        $this->assertSame('Winner', trim($crawler->filter('.match-summary__label')->text()));
        $this->assertSame('Fay PLC', trim($crawler->filter('.match-summary__name')->text()));
        $this->assertSame('green', $crawler->filter('.match-summary__name .team-dot')->attr('data-color'));
        $this->assertSame('samson64, fconroy', preg_replace('/\s+/', ' ', trim($crawler->filter('.match-summary__players')->text())));
        $this->assertSame('1:−6', trim($crawler->filter('.match-summary__score-value')->text()));
        $this->assertSame('1', trim($crawler->filter('.match-summary__score-value .is-lead')->text()));

        // Local time zone of the value is irrelevant – output is normalised to UTC.
        $time = $crawler->filter('.match-summary__fact time');
        $this->assertSame('2026-07-15T15:01:38+00:00', $time->attr('datetime'));
        $this->assertSame('Wed, 15 Jul 2026, 15:01 UTC', trim($time->text()));
        $this->assertSame('21 minutes', trim($crawler->filter('.match-summary__fact dd')->last()->text()));

        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(['Fay PLC', 'Howe-Ernser'], $rows->each(static fn(Crawler $tr): string => trim($tr->filter('td')->eq(1)->text())));
        $this->assertSame(['1', '−6'], $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.match-results__score')->text())));
        $this->assertSame(['is-winner', ''], $rows->each(static fn(Crawler $tr): string => (string) $tr->attr('class')));

        // Each team's players have a cell of their own. The cell says when nobody was
        // recorded, so the tablet layout can leave out the line it would get.
        $this->assertSame(
            [['samson64, fconroy', false], ['—', true]],
            $rows->each(static fn(Crawler $tr): array => [
                preg_replace('/\s+/', ' ', trim($tr->filter('td.match-results__players')->text())),
                str_contains((string) $tr->filter('td.match-results__players')->attr('class'), 'match-results__players--none'),
            ]),
        );
        $this->assertSame('Players', trim($crawler->filter('thead th.match-results__players')->text()));
    }

    public function testFourTeamsWithSharedFirstPlaceNameBothWinners(): void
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame('Bravo and Delta shared the win 1–1 ahead of 2 other teams', preg_replace('/\s+/', ' ', trim($crawler->filter('h1')->text())));
        // Type, then the teams counted from three on, time, length (page match-3).
        $this->assertSame('Official match · 4 teams · Wed, 15 Jul 2026, 17:01 UTC · 1h 5m', trim($crawler->filter('.match-head__eyebrow')->text()));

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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame('Alpha, Bravo and Charlie drew 2–2–2', preg_replace('/\s+/', ' ', trim($crawler->filter('h1')->text())));
        $this->assertCount(1, $crawler->filter('.match-summary__winner--draw'));
        $this->assertSame('Draw', trim($crawler->filter('.match-summary__label')->text()));
        $this->assertSame('Scores level', trim($crawler->filter('.match-summary__name')->text()));
        $this->assertCount(0, $crawler->filter('.match-summary__score-value .is-lead'));
        $this->assertSame('1 minute', trim($crawler->filter('.match-summary__fact dd')->last()->text()));
        $this->assertCount(0, $crawler->filter('table.match-results tbody tr.is-winner'));
    }

    public function testFootnoteSaysWhoEnteredTheMatchAndWhoModifiedItLater(): void
    {
        $crawler = $this->renderShow($this->footnoteMatch(
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
            lastModifiedBy: new ParticipantViewData(7, 'referee'),
            lastModifiedAt: new DateTimeImmutable('2026-07-16 10:30:00', new DateTimeZone('Europe/Berlin')),
        ));

        $notes = $crawler->filter('.match-note');
        $this->assertCount(2, $notes);

        $entry = $notes->eq(0);
        $this->assertStringStartsWith('Entered by referee1', $this->squish($entry->text()));
        $this->assertSame('/users/3/show', $entry->filter('a')->attr('href'));
        $this->assertSame('2026-07-15T18:05:00+00:00', $entry->filter('time')->attr('datetime'));

        $edit = $notes->eq(1);
        $this->assertStringStartsWith('Last modified by referee', $this->squish($edit->text()));
        $link = $edit->filter('a');
        $this->assertSame('referee', trim($link->text()));
        $this->assertSame('/users/7/show', $link->attr('href'));

        // Local time zone of the value is irrelevant – output is normalised to UTC,
        // day first, and says so; the browser converts it for the viewer.
        $time = $edit->filter('time');
        $this->assertSame('2026-07-16T08:30:00+00:00', $time->attr('datetime'));
        $this->assertSame('Thu, 16 Jul 2026, 08:30 UTC', trim($time->text()));
    }

    public function testFootnoteShowsOnlyTheEntryForAMatchNeverModified(): void
    {
        $crawler = $this->renderShow($this->footnoteMatch(
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
            lastModifiedBy: null,
            lastModifiedAt: null,
        ));

        $notes = $crawler->filter('.match-note');
        $this->assertCount(1, $notes);
        $this->assertSame('Entered by referee1 · Wed, 15 Jul 2026, 18:05 UTC', $this->squish($notes->text()));
        $this->assertStringNotContainsString('Last modified', $crawler->text());
    }

    public function testMatchWithoutResultsShowsFactsAndEmptyState(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            5,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [],
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-line')->text())),
        );
        // The change stands apart from the rating it came from, so a theme can
        // emphasise the number without the words (a bold line did not fit its cell).
        $this->assertSame(
            [['+25', '· from 1200'], ['−25', '· from 1200']],
            $rows->each(static fn(Crawler $tr): array => [
                $tr->filter('.rating-line > .rating-change')->text(),
                $tr->filter('.rating-line > .rating-from')->text(),
            ]),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        // "Rated, nothing moved" stays visible (≠ unrated) but carries the zero muting.
        $zeroCells = $crawler->filter('.rating-cell--zero');
        $this->assertCount(2, $zeroCells);
        $this->assertSame(
            ['±0 · from 1200', '±0 · from 1200'],
            $zeroCells->each(static fn(Crawler $cell): string => trim($cell->filter('.rating-line')->text())),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame('Scores level', trim($crawler->filter('.match-summary__name')->text()));
        $rows = $crawler->filter('table.match-results tbody tr');
        $this->assertSame(
            ['1576', '824'],
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-value')->text())),
        );
        $this->assertSame(
            ['−24 · from 1600', '+24 · from 800'],
            $rows->each(static fn(Crawler $tr): string => trim($tr->filter('.rating-line')->text())),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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

    /**
     * A match entered more than a week late says so twice: the lists' tag under
     * the headline, and a note above the entry line that says what it changed
     * (design/daylight README "Match page: a match entered late", page match-late).
     */
    public function testALateEntrySaysWhatItChangedAndWhomToAsk(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            6,
            new DateTimeImmutable('2026-08-09 19:00:00 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Treutel-Olson', 5, 'red', rank: 1, isWinner: true, oldRating: 1200, newRating: 1214),
                $this->teamResult(2, 'Kub-Rempel', 2, 'green', rank: 2, isWinner: false, oldRating: 1210, newRating: 1196),
            ],
            createdBy: new ParticipantViewData(42, 'nth_degree'),
            createdAt: new DateTimeImmutable('2026-08-21 20:00:00 UTC'),
        ));

        $this->assertSame('Entered 12 days after the match', trim($crawler->filter('.match-head .late-tag')->text()));
        $note = $crawler->filter('.match-late');
        $this->assertCount(1, $note);
        $this->assertStringContainsString('alert--warning', (string) $note->attr('class'));
        $this->assertSame('Entered 12 days after the match', trim($note->filter('.alert__title')->text()));
        $this->assertSame(
            'Ratings are counted in the order matches were played, so entering it on 21 Aug 2026 changed the ratings of Treutel-Olson and Kub-Rempel in every match they played since 9 Aug 2026. Questions? Write to nth_degree.',
            preg_replace('/\s+/', ' ', trim($note->filter('p')->last()->text())),
        );
        $this->assertSame('/messages/create?user=42', $note->filter('a')->last()->attr('href'));
        // Above the entry line.
        $this->assertSame(1, $crawler->filter('.match-late + .match-note')->count());
    }

    public function testALateFunMatchOnlyAsks(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            7,
            new DateTimeImmutable('2026-08-09 19:00:00 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 5, null, rank: 1, isWinner: true),
                $this->teamResult(2, 'Bravo', 2, null, rank: 2, isWinner: false),
            ],
            createdBy: new ParticipantViewData(42, 'nth_degree'),
            createdAt: new DateTimeImmutable('2026-08-21 20:00:00 UTC'),
            type: MatchTypeEnum::FUN,
        ));
        $this->assertSame('Questions? Write to nth_degree.', trim($crawler->filter('.match-late p')->last()->text()));
        $this->assertSame('Write to nth_degree', $crawler->filter('.match-late a')->text());

        // A callsign is text, never markup.
        $crawler = $this->renderShow(new MatchViewData(
            7,
            new DateTimeImmutable('2026-08-09 19:00:00 UTC'),
            new DateInterval('PT30M'),
            [$this->teamResult(1, 'Alpha', 5, null, rank: 1, isWinner: true), $this->teamResult(2, 'Bravo', 2, null, rank: 2, isWinner: false)],
            createdBy: new ParticipantViewData(42, '<i>x</i>'),
            createdAt: new DateTimeImmutable('2026-08-21 20:00:00 UTC'),
            type: MatchTypeEnum::FUN,
        ));

        $this->assertCount(0, $crawler->filter('.match-late i'));
        $this->assertSame('Write to <i>x</i>', $crawler->filter('.match-late a')->text());
    }

    public function testAMatchEnteredInTimeHasNoLateNote(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            8,
            new DateTimeImmutable('2026-08-09 19:00:00 UTC'),
            new DateInterval('PT30M'),
            [$this->teamResult(1, 'Alpha', 5, null, rank: 1, isWinner: true), $this->teamResult(2, 'Bravo', 2, null, rank: 2, isWinner: false)],
            createdBy: new ParticipantViewData(42, 'nth_degree'),
            createdAt: new DateTimeImmutable('2026-08-15 20:00:00 UTC'),
        ));

        $this->assertCount(0, $crawler->filter('.late-tag, .match-late'));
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

    private function footnoteMatch(
        ParticipantViewData $createdBy,
        DateTimeImmutable $createdAt,
        ?ParticipantViewData $lastModifiedBy,
        ?DateTimeImmutable $lastModifiedAt,
    ): MatchViewData {
        $winner = $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true);

        return new MatchViewData(
            21,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT20M'),
            [$winner, $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false)],
            winners: [$winner],
            lastModifiedBy: $lastModifiedBy,
            lastModifiedAt: $lastModifiedAt,
            createdBy: $createdBy,
            createdAt: $createdAt,
        );
    }

    private function squish(string $text): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($text));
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
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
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
