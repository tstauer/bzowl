<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Dto\ParticipantViewData;
use App\Dto\RecordingViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use App\Service\ListPaginator;
use App\Service\MatchService;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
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
    public function testShowPageRendersHeadResultAndEntry(): void
    {
        $client = static::createClient();
        $match = $this->anyMatchWithResults();

        $crawler = $client->request('GET', sprintf('/matches/%d/show', $match->id));

        $this->assertResponseIsSuccessful();

        // Exactly one h1 – accessibility heading hierarchy starts at the top.
        $this->assertCount(1, $crawler->filter('h1'));
        $this->assertSame(sprintf('Match #%d', $match->id), trim($crawler->filter('nav.breadcrumb [aria-current="page"]')->text()));
        $this->assertMatchesRegularExpression('/^(Official|Fun match) .+ UTC .+$/u', trim($crawler->filter('.match-head__meta')->text()));

        // The server writes UTC, labelled as such; the browser converts it for the viewer.
        $time = $crawler->filter('.match-head__meta time')->first();
        $this->assertSame($match->timestamp->setTimezone(new DateTimeZone('UTC'))->format('c'), $time->attr('datetime'));
        $this->assertStringEndsWith(' UTC', trim($time->text()));

        // One row per team; the old summary card and table are gone.
        $this->assertCount(count($match->results), $crawler->filter('ol.standing .standing__row'));
        $this->assertCount(0, $crawler->filter('.match-summary, table.match-results'));

        $entry = $crawler->filter('.match-note')->first();
        $this->assertStringStartsWith('Entered ', trim($entry->text()));
        $this->assertSame(sprintf('/users/%d/show', $match->createdBy->id), $entry->filter('a')->attr('href'));

        $this->assertCount(0, $crawler->filter('.page-actions, .has-page-actions'));
    }

    /**
     * "Result": one row per team by place, the same for any number of teams
     * (design/daylight README "Match page: result, players, entry"; page match).
     */
    public function testTwoTeamsShowTheResultByPlace(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            20,
            new DateTimeImmutable('2026-07-15 17:01:38', new DateTimeZone('Europe/Berlin')),
            new DateInterval('PT21M'),
            [
                $this->teamResult(9, 'Howe-Ernser', -6, 'red', rank: 2, isWinner: false),
                $this->teamResult(1, 'Fay PLC', 1, 'green', rank: 1, isWinner: true, players: ['samson64', 'fconroy']),
            ],
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        // The result as a sentence (MatchHeadlineTest has every case), the score on one line.
        $this->assertSame('Fay PLC beat Howe-Ernser 1–−6 · BZOWL', trim($crawler->filter('title')->text()));
        $this->assertSame('Fay PLC beat Howe-Ernser 1–−6', $this->squish($crawler->filter('h1')->text()));
        $this->assertSame('1–−6', $crawler->filter('h1 .nobr')->last()->text());
        // Type · date and time (UTC) · duration; the number lives in the breadcrumb.
        $this->assertSame('Official Wed, 15 Jul 2026, 15:01 UTC 21 min', trim($crawler->filter('.match-head__meta')->text()));

        $this->assertSame('Result', trim($crawler->filter('#result-title')->text()));
        $this->assertSame(['Place', 'Team', 'Score'], $crawler->filter('.standing__header span')->each(static fn (Crawler $c): string => $c->text()));
        $this->assertSame('true', $crawler->filter('.standing__header')->attr('aria-hidden'));
        $rows = $crawler->filter('.standing__row');
        $this->assertSame(
            [['1st', 'Fay PLC', 'Green', '1'], ['2nd', 'Howe-Ernser', 'Red', '−6']],
            $rows->each(fn (Crawler $row): array => [
                $this->squish($row->filter('.standing__place')->text()),
                $row->filter('.standing__name')->text(),
                $row->filter('.standing__colour')->text(),
                $row->filter('.standing__num')->text(),
            ]),
        );
        $this->assertSame('/teams/1/show', $rows->first()->filter('.standing__name a')->attr('href'));
        $this->assertSame('green', $rows->first()->filter('.standing__colour .team-dot')->attr('data-color'));
        // The winner's bar; no "Winner" tag, "1st" says it.
        $this->assertSame(['standing__row is-winner', 'standing__row'], $rows->each(static fn (Crawler $r): string => (string) $r->attr('class')));
    }

    public function testFourTeamsShowSharedPlacesAndATeamWithoutColour(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            99,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT1H5M'),
            [
                $this->teamResult(1, 'Alpha', -2, 'blue', rank: 3, isWinner: false),
                $this->teamResult(2, 'Bravo', 1, 'red', rank: 1, isWinner: true),
                $this->teamResult(3, 'Charlie', -6, null, rank: 4, isWinner: false),
                $this->teamResult(4, 'Delta', 1, 'purple', rank: 1, isWinner: true),
            ],
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame('Bravo and Delta shared the win 1–1 ahead of 2 other teams', $this->squish($crawler->filter('h1')->text()));
        // Type, then the teams counted from three on, time, length (page match-3).
        $this->assertSame('Official 4 teams Wed, 15 Jul 2026, 17:01 UTC 1h 5m', trim($crawler->filter('.match-head__meta')->text()));

        $this->assertSame(['Official', '4 teams'], $crawler->filter('.match-head__meta .badge')->each(static fn (Crawler $tag): string => trim($tag->text())));

        $rows = $crawler->filter('.standing__row');
        $this->assertSame(
            ['1st shared', '1st shared', '3rd', '4th'],
            $rows->each(fn (Crawler $row): string => $this->squish($row->filter('.standing__place')->text())),
        );
        $this->assertSame(['Bravo', 'Delta', 'Alpha', 'Charlie'], $rows->each(static fn (Crawler $row): string => $row->filter('.standing__name')->text()));
        $this->assertCount(2, $crawler->filter('.standing__row.is-winner'));
        // A team without a recorded colour shows only its name: no circle, no words, no dash.
        $this->assertCount(0, $rows->last()->filter('.standing__colour, .team-dot'));
        $this->assertSame('Charlie', $this->squish($rows->last()->filter('.standing__team')->text()));
        // Not rated, said once under the result.
        $this->assertCount(1, $crawler->filter('ol.standing.standing--unrated'));
        $this->assertSame(
            'Not rated: the league rates matches between two teams only. It decides later how matches with 4 teams count.',
            trim($crawler->filter('.standing-note')->text()),
        );
    }

    public function testDrawHasNoWinnerBar(): void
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
            isDraw: true,
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame('Alpha, Bravo and Charlie drew 2–2–2', $this->squish($crawler->filter('h1')->text()));
        $this->assertCount(0, $crawler->filter('.standing__row.is-winner'));
        $this->assertSame(['1st shared', '1st shared', '1st shared'], $crawler->filter('.standing__place')->each(fn (Crawler $c): string => $this->squish($c->text())));
    }

    /**
     * One line under the match: "Entered … by … · last edited … by …"
     * (design/daylight README "Match page: result, players, entry").
     */
    public function testTheEntryLineSaysWhoEnteredTheMatchAndWhoEditedItLater(): void
    {
        $crawler = $this->renderShow($this->footnoteMatch(
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
            lastModifiedBy: new ParticipantViewData(7, 'referee'),
            lastModifiedAt: new DateTimeImmutable('2026-07-16 10:30:00', new DateTimeZone('Europe/Berlin')),
        ));

        $line = $crawler->filter('.match-note');
        $this->assertCount(1, $line);
        $this->assertSame(
            'Entered Wed, 15 Jul 2026, 18:05 UTC by referee1 · last edited Thu, 16 Jul 2026, 08:30 UTC by referee',
            $this->squish($line->text()),
        );
        $this->assertSame(['/users/3/show', '/users/7/show'], $line->filter('a')->each(static fn (Crawler $a): string => (string) $a->attr('href')));
        // Normalised to UTC; the browser converts it for the viewer.
        $this->assertSame(['2026-07-15T18:05:00+00:00', '2026-07-16T08:30:00+00:00'], $line->filter('time')->each(static fn (Crawler $t): string => (string) $t->attr('datetime')));
    }

    public function testTheEntryLineOfAMatchNeverEditedNamesTheEntryOnly(): void
    {
        $crawler = $this->renderShow($this->footnoteMatch(
            createdBy: new ParticipantViewData(3, '<i>ref</i>'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
            lastModifiedBy: null,
            lastModifiedAt: null,
        ));

        $this->assertSame('Entered Wed, 15 Jul 2026, 18:05 UTC by <i>ref</i>', $this->squish($crawler->filter('.match-note')->text()));
        $this->assertCount(0, $crawler->filter('.match-note i'));
    }

    public function testMatchWithoutResultsSaysSo(): void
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
        $this->assertCount(0, $crawler->filter('ol.standing, .match-players'));
        $this->assertSame('No results recorded for this match.', trim($crawler->filter('.match-result em')->text()));
    }

    public function testFunMatchSaysSoInTheHeadAndHasNoRatings(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            30,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true, oldRating: 1200, newRating: 1200),
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false, oldRating: 1200, newRating: 1200),
            ],
            type: MatchTypeEnum::FUN,
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertStringStartsWith('Fun match ', trim($crawler->filter('.match-head__meta')->text()));
        $this->assertCount(1, $crawler->filter('ol.standing--unrated'));
        $this->assertCount(0, $crawler->filter('.standing__delta, .standing-note'));
    }

    public function testRatedMatchShowsTheChangeAndTheRatingBeforeAndAfter(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            40,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT45M'),
            [
                $this->teamResult(1, 'Alpha', 7, 'red', rank: 1, isWinner: true, oldRating: 1200, newRating: 1225),
                $this->teamResult(2, 'Bravo', 2, 'blue', rank: 2, isWinner: false, oldRating: 1200, newRating: 1175),
            ],
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame(['Place', 'Team', 'Score', 'Rating'], $crawler->filter('.standing__header span')->each(static fn (Crawler $c): string => $c->text()));
        $rows = $crawler->filter('.standing__row');
        // Explicit plus for gains, real minus for losses — no colour dependence.
        $this->assertSame(
            [['+25', '1200 → 1225', 'up'], ['−25', '1200 → 1175', 'down']],
            $rows->each(fn (Crawler $row): array => [
                $row->filter('.rating-change')->text(),
                $this->squish($row->filter('.standing__rating')->text()),
                str_replace('rating-cell rating-cell--', '', (string) $row->filter('.rating-cell')->attr('class')),
            ]),
        );
        $this->assertSame(
            'Rating moved 25 points for a full 45-minute match: what one team wins, the other loses.',
            trim($crawler->filter('.standing-note')->text()),
        );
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
            isDraw: true,
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        // "Rated, nothing moved" stays visible (≠ unrated) but carries the zero muting.
        $this->assertSame(['±0', '±0'], $crawler->filter('.rating-cell--zero .rating-change')->each(static fn (Crawler $c): string => $c->text()));
        $this->assertSame(
            'Rating moved 0 points for a full 30-minute match: what one team wins, the other loses.',
            trim($crawler->filter('.standing-note')->text()),
        );
    }

    public function testDrawWithUnevenRatingsMovesInOppositeDirections(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            44,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 5, 'red', rank: 1, isWinner: false, oldRating: 1600, newRating: 1576),
                $this->teamResult(2, 'Bravo', 5, 'blue', rank: 1, isWinner: false, oldRating: 800, newRating: 824),
            ],
            isDraw: true,
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame(['−24', '+24'], $crawler->filter('.rating-change')->each(static fn (Crawler $c): string => $c->text()));
        $this->assertStringStartsWith('Rating moved 24 points', trim($crawler->filter('.standing-note')->text()));
    }

    public function testRatedMatchWithoutRatingDataShowsNoRatings(): void
    {
        // Legacy rows: the match is rated, but old/newRating were never recorded.
        $crawler = $this->renderShow(new MatchViewData(
            43,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true),
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertCount(1, $crawler->filter('ol.standing--unrated'));
        $this->assertCount(0, $crawler->filter('.standing__delta, .standing-note'));
    }

    /** One tag says the type, for both types (design/daylight page match, agreed 2026-10-27). */
    public function testOfficialMatchHasTheTagOfficial(): void
    {
        $crawler = $this->renderShow(new MatchViewData(
            31,
            new DateTimeImmutable('2026-07-15 17:01:38 UTC'),
            new DateInterval('PT30M'),
            [
                $this->teamResult(1, 'Alpha', 3, 'red', rank: 1, isWinner: true),
                $this->teamResult(2, 'Bravo', 1, 'blue', rank: 2, isWinner: false),
            ],
            createdBy: new ParticipantViewData(3, 'referee1'),
            createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'),
        ));

        $this->assertSame(['Official'], $crawler->filter('.badge')->each(static fn(Crawler $badge): string => trim($badge->text())));
        $this->assertStringNotContainsString('Fun match', $crawler->text());
    }

    /**
     * "Players": one box per team that has them; a sentence for the rest
     * (design/daylight README "Match page: players not recorded").
     */
    public function testPlayersStandInOneBoxPerTeam(): void
    {
        $crawler = $this->renderShow($this->playersMatch([['samson64', 'fconroy'], ['<b>x</b>']]));

        $this->assertSame('Players', trim($crawler->filter('#players-title')->text()));
        $boxes = $crawler->filter('.lineups .lineup');
        $this->assertSame(['Alpha', 'Bravo'], $boxes->each(static fn (Crawler $b): string => $b->filter('h3.lineup__title')->text()));
        $this->assertSame(['samson64', 'fconroy'], $boxes->first()->filter('.lineup__player a')->each(static fn (Crawler $a): string => $a->text()));
        $this->assertSame('/users/100/show', $boxes->first()->filter('.lineup__player a')->attr('href'));
        $this->assertCount(0, $crawler->filter('.lineup b'));
        $this->assertCount(0, $crawler->filter('.lineups-note'));
    }

    /** In a rated match each player shows the rating after it and the change. */
    public function testPlayersOfARatedMatchShowTheirRating(): void
    {
        $alpha = new MatchResultViewData(1, 'Alpha', 5, null, [new ParticipantViewData(7, 'candido', 1250, 1240), new ParticipantViewData(8, 'newbie')], 1, true, 1200, 1214);
        $bravo = new MatchResultViewData(2, 'Bravo', 3, null, [new ParticipantViewData(9, 'vhackett', 1180, 1180)], 2, false, 1258, 1244);
        $crawler = $this->renderShow(new MatchViewData(51, new DateTimeImmutable('2026-07-15 17:01:38 UTC'), new DateInterval('PT30M'), [$alpha, $bravo],
            createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC')));

        $this->assertSame(
            ['candido 1240 −10', 'newbie', 'vhackett 1180 ±0'],
            $crawler->filter('.lineup__player')->each(fn (Crawler $li): string => $this->squish($li->text())),
        );
        $this->assertSame(['down', 'zero'], $crawler->filter('.lineup__rating .rating-cell')->each(
            static fn (Crawler $c): string => str_replace('rating-cell rating-cell--', '', (string) $c->attr('class')),
        ));
    }

    /** design/daylight pages match-colour and match-colour-fun. */
    public function testASideWithoutATeamShowsItsColourOnceAndNoLink(): void
    {
        $crawler = $this->renderShow($this->colourMatch());

        $this->assertSame('Red beat Bravo 8–4', $this->squish($crawler->filter('h1')->text()));
        $this->assertCount(0, $crawler->filter('h1 .team-dot'));
        [$red, $bravo] = [$crawler->filter('.standing__row')->eq(0), $crawler->filter('.standing__row')->eq(1)];
        $this->assertSame('Red', $this->squish($red->filter('.standing__team')->text()));
        $this->assertCount(0, $red->filter('a, .standing__colour'));
        $this->assertSame('red', $red->filter('.team-dot')->attr('data-color'));
        $this->assertSame('/teams/2/show', $bravo->filter('a')->attr('href'));
        $this->assertSame('Green', $this->squish($bravo->filter('.standing__colour')->text()));
        $this->assertSame(['Red', 'Bravo'], $crawler->filter('.lineup__title')->each(fn (Crawler $h): string => $this->squish($h->text())));
    }

    public function testATeamAgainstAColourRatesOnlyThePlayers(): void
    {
        $crawler = $this->renderShow($this->colourMatch());

        $this->assertSame('Only the players are rated, as one side has no league team. The match does not count in the season standings.',
            $this->squish($crawler->filter('.standing-note')->text()));
        $this->assertCount(1, $crawler->filter('.standing--unrated'));
        $this->assertSame(['candido 1225 +25', 'vhackett 1175 −25'], $crawler->filter('.lineup__player')->each(fn (Crawler $li): string => $this->squish($li->text())));
    }

    public function testATeamAgainstAColourWithoutPlayersOnBothSidesSaysWhyNobodyIsRated(): void
    {
        $crawler = $this->renderShow($this->colourMatch(rated: false));

        $this->assertSame('Not rated: one side has no league team, and players are not recorded on both sides.',
            $this->squish($crawler->filter('.standing-note')->text()));
        $this->assertCount(0, $crawler->filter('.lineup__rating'));
        $this->assertSame('Players were not recorded for the other team.', $this->squish($crawler->filter('.lineups-note')->text()));
    }

    public function testAFunMatchOfTwoColoursNeedsNoNote(): void
    {
        $crawler = $this->renderShow($this->colourMatch(rated: false, type: MatchTypeEnum::FUN));

        $this->assertCount(0, $crawler->filter('.standing-note'));
    }

    /** Nobody's team rating changed, so no team is named. */
    public function testALateMatchAgainstAColourChangedTheRatingsOfItsPlayers(): void
    {
        $crawler = $this->renderShow($this->colourMatch(enteredAt: '2026-07-28 18:05:00 UTC'));

        $this->assertSame('Ratings are counted in the order matches were played, so entering it on 28 Jul 2026 changed the ratings of its players in every match they played since 15 Jul 2026. Questions? Write to referee1.',
            $this->squish($crawler->filter('.match-late p')->last()->text()));
    }

    /** With one color among three sides, two league teams are left to name. */
    public function testOtherMatchesNameTheTwoLeagueTeams(): void
    {
        $match = new MatchViewData(60, new DateTimeImmutable('2026-07-15 17:01:38 UTC'), new DateInterval('PT30M'), [
            $this->teamResult(1, 'Alpha', 6, 'red', 1, true),
            new MatchResultViewData(null, 'Blue', 4, 'blue', [], 2),
            $this->teamResult(2, 'Bravo', 1, 'green', 3, false),
        ], createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'));

        $crawler = $this->renderShow($match, otherMatches: [$this->twoTeams('Alpha', 'Bravo')]);

        $this->assertSame('Other matches between Alpha and Bravo', $this->squish($crawler->filter('#more-results-title')->text()));
    }

    /** "Red" beats "Bravo"; rated: with a player on both sides, whose ratings moved. */
    private function colourMatch(bool $rated = true, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL, string $enteredAt = '2026-07-15 18:05:00 UTC'): MatchViewData
    {
        return new MatchViewData(22, new DateTimeImmutable('2026-07-15 17:01:38 UTC'), new DateInterval('PT30M'), [
            new MatchResultViewData(null, 'Red', 8, 'red', [$rated ? new ParticipantViewData(7, 'candido', 1200, 1225) : new ParticipantViewData(7, 'candido')], 1, true),
            new MatchResultViewData(2, 'Bravo', 4, 'green', $rated ? [new ParticipantViewData(9, 'vhackett', 1200, 1175)] : [], 2, false),
        ], createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable($enteredAt), type: $type);
    }

    public function testPlayersOfAFunMatchShowNoRating(): void
    {
        $alpha = new MatchResultViewData(1, 'Alpha', 5, null, [new ParticipantViewData(7, 'candido', 1250, 1250)], 1, true);
        $bravo = new MatchResultViewData(2, 'Bravo', 3, null, [], 2, false);
        $crawler = $this->renderShow(new MatchViewData(52, new DateTimeImmutable('2026-07-15 17:01:38 UTC'), new DateInterval('PT30M'), [$alpha, $bravo],
            createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'), type: MatchTypeEnum::FUN));

        $this->assertCount(0, $crawler->filter('.lineup__rating'));
    }

    public function testNoPlayersRecordedIsOneSentence(): void
    {
        $crawler = $this->renderShow($this->playersMatch([[], []], rated: true));

        $this->assertCount(0, $crawler->filter('.lineups'));
        $this->assertSame(
            'Players were not recorded for this match. Recording them is optional; without them, player ratings stay as they were.',
            trim($crawler->filter('.lineups-note')->text()),
        );
    }

    public function testSomeTeamsWithoutPlayersAreCounted(): void
    {
        $crawler = $this->renderShow($this->playersMatch([['samson64'], []]));
        $this->assertCount(1, $crawler->filter('.lineup'));
        $this->assertSame('Players were not recorded for the other team.', trim($crawler->filter('.lineups-note')->text()));

        $crawler = $this->renderShow($this->playersMatch([['samson64'], [], []]));
        $this->assertSame('Players were not recorded for the other 2 teams.', trim($crawler->filter('.lineups-note')->text()));
    }

    /** @param list<list<string>> $players per team, by place */
    private function playersMatch(array $players, bool $rated = false): MatchViewData
    {
        $results = [];
        foreach ($players as $i => $names) {
            $results[] = $this->teamResult($i + 1, ['Alpha', 'Bravo', 'Charlie'][$i], 9 - $i, null, rank: $i + 1, isWinner: $i === 0, players: $names,
                oldRating: $rated ? 1200 : null, newRating: $rated ? ($i === 0 ? 1210 : 1190) : null);
        }

        return new MatchViewData(50, new DateTimeImmutable('2026-07-15 17:01:38 UTC'), new DateInterval('PT30M'), $results,
            createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-07-15 18:05:00 UTC'));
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
        $this->assertCount(1, $note->filter('svg.alert__icon[aria-hidden="true"]'), 'the clock of its tag');
        $this->assertCount(1, $note);
        $this->assertStringContainsString('alert--warning', (string) $note->attr('class'));
        $this->assertSame('Entered 12 days after the match', trim($note->filter('.alert__title')->text()));
        $this->assertSame(
            'Ratings are counted in the order matches were played, so entering it on 21 Aug 2026 changed the ratings of Treutel-Olson and Kub-Rempel in every match they played since 9 Aug 2026. Questions? Write to nth_degree.',
            preg_replace('/\s+/', ' ', trim($note->filter('p')->last()->text())),
        );
        $this->assertSame('/messages/create?user=42', $note->filter('a')->last()->attr('href'));
        // Above the entry line.
        $this->assertCount(1, $crawler->filter('.match-late + .match-note'));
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

    /**
     * Below the match: the other matches of its teams in the match list's
     * table (design/daylight README "Match page: result, players, entry",
     * "Below the match"; "Match page: three teams").
     */
    public function testOtherMatchesBetweenTheTwoTeamsFollowTheMatch(): void
    {
        $other = new MatchViewData(11, new DateTimeImmutable('2026-09-12 19:30:00 UTC'), new DateInterval('PT30M'), [
            $this->teamResult(2, 'Leffler-Stark', 4, null, rank: 1, isWinner: true),
            $this->teamResult(1, 'Treutel-Olson', 2, null, rank: 2, isWinner: false),
        ], createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-09-12 20:30:00 UTC'));

        $crawler = $this->renderShow($this->twoTeams('Treutel-Olson', 'Leffler-Stark'), otherMatches: [$other]);

        $section = $crawler->filter('section.more-results');
        $this->assertSame('Other matches between Treutel-Olson and Leffler-Stark', $this->squish($section->filter('h2')->text()));
        $this->assertSame('Other matches between Treutel-Olson and Leffler-Stark, by date played', trim($section->filter('table caption')->text()));
        $this->assertSame('/matches/11/show', $section->filter('.match-table__date-row a')->attr('href'));
        $this->assertSame(['Leffler-Stark', 'Treutel-Olson'], $section->filter('.match-table__team a')->each(static fn (Crawler $a): string => $a->text()));
    }

    public function testThreeTeamsHeadTheOtherMatchesAsBetweenTwoOfThem(): void
    {
        $match = new MatchViewData(21, new DateTimeImmutable('2026-09-27 18:00:00 UTC'), new DateInterval('PT30M'), [
            $this->teamResult(1, 'Treutel-Olson', 6, null, rank: 1, isWinner: true),
            $this->teamResult(3, 'Corwin Ltd', 4, null, rank: 2, isWinner: false),
            $this->teamResult(2, 'Leffler-Stark', 1, null, rank: 3, isWinner: false),
        ], createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-09-27 18:52:00 UTC'));

        $crawler = $this->renderShow($match, otherMatches: [$this->twoTeams('Treutel-Olson', 'Corwin Ltd')]);

        $this->assertSame('Other matches between two of these teams', trim($crawler->filter('section.more-results h2')->text()));
        $this->assertSame('Other matches between two of these teams, by date played', trim($crawler->filter('section.more-results caption')->text()));
    }

    public function testWithoutOtherMatchesThereIsNoSection(): void
    {
        $crawler = $this->renderShow($this->twoTeams('Alpha', 'Bravo'));

        $this->assertCount(0, $crawler->filter('section.more-results'));
    }

    /**
     * The map in the head, the recording under the entry line; whatever is
     * missing leaves no trace (design/daylight README "Match page: map and
     * recording").
     */
    #[DataProvider('mapsAndRecordings')]
    public function testTheMapAndTheRecordingShowWhenTheyAreKnown(?string $map, ?string $recording): void
    {
        $crawler = $this->renderShow($this->twoTeams('Alpha', 'Bravo'), recording: $recording, map: $map);

        $meta = $this->squish($crawler->filter('.match-head__meta')->text());
        $notes = $crawler->filter('.match-note')->each(fn (Crawler $note): string => $this->squish($note->text()));
        $this->assertSame($map === null ? '30 min' : '30 min Map: ' . $map, substr($meta, (int) strpos($meta, '30 min')));
        $this->assertSame($recording === null ? [] : ['Recording on the game server: ' . $recording], array_slice($notes, 1));
        $this->assertStringStartsWith('Entered ', $notes[0]);
        $this->assertCount($map === null ? 0 : 1, $crawler->filter('.match-head__map'));
        $this->assertCount(0, $crawler->filter('.match-head__map a, .match-note--recording a'));
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function mapsAndRecordings(): iterable
    {
        yield 'both' => ['hix', '20260926-1930-official-Alpha-vs-Bravo.rec'];
        yield 'a map alone' => ['hix', null];
        yield 'a recording alone' => [null, '20260926-1930-official-Alpha-vs-Bravo.rec'];
        yield 'neither' => [null, null];
        yield 'names with markup' => ['<b>hix</b>', '<script>x</script>.rec'];
    }

    public function testTheServerShowsWithoutALink(): void
    {
        $crawler = $this->renderShow($this->twoTeams('Alpha', 'Bravo'), server: '<b>Owl</b> CTF', recording: 'a.rec');

        $this->assertSame('Server: <b>Owl</b> CTF', $crawler->filter('.match-head__server')->text());
        $this->assertCount(0, $crawler->filter('.match-head__server a'));
        $this->assertSame('Recording on <b>Owl</b> CTF: a.rec', $this->squish($crawler->filter('.match-note')->last()->text()));
    }

    public function testAMatchOfThreeTeamsShowsMapAndRecordingAlike(): void
    {
        $match = new MatchViewData(21, new DateTimeImmutable('2026-09-27 18:00:00 UTC'), new DateInterval('PT30M'), [
            $this->teamResult(1, 'Alpha', 6, null, rank: 1, isWinner: true),
            $this->teamResult(2, 'Bravo', 4, null, rank: 2, isWinner: false),
            $this->teamResult(3, 'Charlie', 1, null, rank: 3, isWinner: false),
        ], createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-09-27 18:52:00 UTC'));

        $crawler = $this->renderShow($match, recording: '20260927-1800-official-3-teams.rec', map: 'hix', server: 'Owl CTF');

        $this->assertStringEndsWith('30 min Server: Owl CTF Map: hix', $this->squish($crawler->filter('.match-head__meta')->text()));
        $this->assertSame('Recording on Owl CTF: 20260927-1800-official-3-teams.rec', $this->squish($crawler->filter('.match-note')->last()->text()));
    }

    private function twoTeams(string $winner, string $loser): MatchViewData
    {
        return new MatchViewData(20, new DateTimeImmutable('2026-09-26 19:30:00 UTC'), new DateInterval('PT30M'), [
            $this->teamResult(1, $winner, 5, null, rank: 1, isWinner: true),
            $this->teamResult(2, $loser, 3, null, rank: 2, isWinner: false),
        ], createdBy: new ParticipantViewData(3, 'referee1'), createdAt: new DateTimeImmutable('2026-09-26 20:31:00 UTC'));
    }

    /** @param list<MatchViewData> $otherMatches */
    private function renderShow(MatchViewData $match, bool $canManage = false, array $otherMatches = [], ?string $recording = null, ?string $map = null, ?string $server = null): Crawler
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
            'otherMatches' => $otherMatches,
            'server' => $server,
            'map' => $map,
            'recording' => $recording === null ? null : new RecordingViewData($recording, $server),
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
}
