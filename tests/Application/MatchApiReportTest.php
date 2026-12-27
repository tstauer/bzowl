<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchReportEntity;
use App\Entity\MatchResultEntity;
use App\Entity\ServerEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\MessageFolderEnum;
use App\Enum\UserStatusEnum;
use App\Service\MatchReportService;

/**
 * POST /api/v1/matches: a game server reports a match that was played. The
 * website stores it like a match a referee entered, ratings included.
 */
final class MatchApiReportTest extends MatchApiTestCase
{
    private const string PATH = '/api/v1/matches';
    private const string FIXTURES = __DIR__ . '/../fixtures/match-api/';

    private ServerEntity $server;
    private string $token;
    private TeamEntity $teamA;
    private TeamEntity $teamB;
    /** @var list<string> */
    private array $bzidsA;
    /** @var list<string> */
    private array $bzidsB;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->server, $this->token] = $this->persistServerWithToken();
        $this->bzidsA = [$this->uniqueBzid(), $this->uniqueBzid()];
        $this->bzidsB = [$this->uniqueBzid(), $this->uniqueBzid()];
        $this->teamA = $this->persistTeam($this->bzidsA);
        $this->teamB = $this->persistTeam($this->bzidsB);
    }

    public function testOfficialMatchIsStoredWithTeamsScoresAndPlayers(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);

        self::assertResponseStatusCodeSame(201);
        $match = $this->storedMatch($this->json()['match_id']);
        self::assertSame(MatchTypeEnum::OFFICIAL, $match->type);
        self::assertSame('2026-09-01T18:00:03+00:00', $match->timestamp->format(DATE_ATOM));
        self::assertSame([0, 30, 0], [$match->duration->h, $match->duration->i, $match->duration->s]);

        self::assertCount(2, $match->results);
        $red = $this->resultOf($match, $this->teamA);
        self::assertSame(3, $red->score);
        self::assertSame('red', $red->teamColor);
        self::assertEqualsCanonicalizing($this->bzidsA, $this->bzidsOf($red));
        $green = $this->resultOf($match, $this->teamB);
        self::assertSame(1, $green->score);
        self::assertSame('green', $green->teamColor);
        self::assertEqualsCanonicalizing($this->bzidsB, $this->bzidsOf($green));
    }

    public function testOfficialMatchIsRated(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);

        $match = $this->storedMatch($this->json()['match_id']);
        // Two new teams, a clear win over the full 30 minutes: 25 points change hands.
        self::assertSame([1200, 1225], [$this->resultOf($match, $this->teamA)->oldRating, $this->resultOf($match, $this->teamA)->newRating]);
        self::assertSame([1200, 1175], [$this->resultOf($match, $this->teamB)->oldRating, $this->resultOf($match, $this->teamB)->newRating]);
        // The players are rated too.
        foreach ($match->results as $result) {
            foreach ($result->participations as $participation) {
                self::assertNotNull($participation->newRating);
            }
        }
    }

    public function testAnswerTellsTheGameServerWhatWasStored(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);

        $data = $this->json();
        self::assertSame('ok', $data['status']);
        self::assertFalse($data['duplicate']);
        self::assertStringEndsWith(sprintf('/matches/%d/show', $data['match_id']), $data['url']);
        self::assertSame([
            ['team_id' => $this->teamA->id, 'team_name' => $this->teamA->name, 'score' => 3, 'old_rating' => 1200, 'new_rating' => 1225],
            ['team_id' => $this->teamB->id, 'team_name' => $this->teamB->name, 'score' => 1, 'old_rating' => 1200, 'new_rating' => 1175],
        ], $data['teams']);
        self::assertSame([], $data['warnings']);
    }

    public function testMatchIsEnteredByTheMatchApiUserAndNotMarkedAsModified(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);

        $match = $this->storedMatch($this->json()['match_id']);
        self::assertSame(MatchReportService::API_USER_BZID, $match->createdBy->bzbbId);
        self::assertSame(MatchReportService::API_USER_NAME, $match->createdBy->username);
        // Nobody can log in as the API, and it is no player in the lists.
        self::assertSame(UserStatusEnum::LOGIN_DISABLED, $match->createdBy->status);
        self::assertNull($match->getLastModifiedBy());
        self::assertNull($match->getLastModifiedAt());
    }

    public function testEveryReportIsEnteredByTheSameUser(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);
        $first = $this->storedMatch($this->json()['match_id']);

        $this->postJson(self::PATH, $this->report(['id' => self::uuid()]), $this->token);
        $second = $this->storedMatch($this->json()['match_id']);

        self::assertNotSame($first->id, $second->id);
        self::assertSame($first->createdBy->id, $second->createdBy->id);
        self::assertCount(1, $this->entityManager->getRepository(UserEntity::class)->findBy(['bzbbId' => MatchReportService::API_USER_BZID]));
    }

    public function testReportRemembersTheServerThatSentIt(): void
    {
        [$server, $token] = $this->persistServerWithToken();
        $report = $this->report();

        $this->postJson(self::PATH, $report, $token);

        $stored = $this->entityManager->getRepository(MatchReportEntity::class)->findOneBy(['reportId' => $report['id']]);
        self::assertInstanceOf(MatchReportEntity::class, $stored);
        self::assertSame($server, $stored->server);
        self::assertSame($server, $stored->match->server);
        self::assertSame($this->json()['match_id'], $stored->match->id);
    }

    public function testSameReportSentAgainStoresNoSecondMatch(): void
    {
        // The game server repeats a report when it got no answer the first time.
        $report = $this->report();
        $this->postJson(self::PATH, $report, $this->token);
        self::assertResponseStatusCodeSame(201);
        $first = $this->json();
        $matches = $this->entityManager->getRepository(MatchEntity::class)->count([]);
        // The repeat is another request: it must read the match from the database, not from memory.
        $this->entityManager->clear();

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        $second = $this->json();
        self::assertSame('ok', $second['status']);
        self::assertTrue($second['duplicate']);
        self::assertSame($first['match_id'], $second['match_id']);
        self::assertSame($first['teams'], $second['teams']);
        self::assertSame($matches, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testFunMatchIsStoredWithoutRatings(): void
    {
        $this->postJson(self::PATH, $this->report(['type' => 'fun']), $this->token);

        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        $match = $this->storedMatch($data['match_id']);
        self::assertSame(MatchTypeEnum::FUN, $match->type);
        self::assertNull($this->resultOf($match, $this->teamA)->newRating);
        self::assertNull($data['teams'][0]['old_rating']);
        self::assertNull($data['teams'][0]['new_rating']);
    }

    public function testMatchFinishedAtTheMinimumDurationCountsHalf(): void
    {
        // 15 of 30 minutes: the shortest match the league counts.
        $this->postJson(self::PATH, $this->report(['duration_seconds' => 900]), $this->token);

        self::assertResponseStatusCodeSame(201);
        $match = $this->storedMatch($this->json()['match_id']);
        self::assertSame([0, 15, 0], [$match->duration->h, $match->duration->i, $match->duration->s]);
        // Half of the 25 points of a full match, rounded.
        self::assertSame(1213, $this->resultOf($match, $this->teamA)->newRating);
        self::assertSame(1187, $this->resultOf($match, $this->teamB)->newRating);
    }

    public function testMatchShorterThanTheMinimumDurationIsRefused(): void
    {
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $this->report(['duration_seconds' => 899]), $this->token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('validation_failed', $data['code']);
        self::assertSame('invalid_field', $data['errors'][0]['code']);
        self::assertSame('duration_seconds', $data['errors'][0]['field']);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testReceiptKeepsMapRecordingAndSenderAddress(): void
    {
        $report = $this->report(['map' => 'hix', 'recording' => '20260901-1800-official.rec']);
        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.7');

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        $receipt = $this->entityManager->getRepository(MatchReportEntity::class)->findOneBy(['reportId' => $report['id']]);
        self::assertInstanceOf(MatchReportEntity::class, $receipt);
        self::assertSame('hix', $receipt->map);
        self::assertSame('20260901-1800-official.rec', $receipt->recording);
        // To be sure afterwards which machine used the token.
        self::assertSame('203.0.113.7', $receipt->senderAddress);
    }

    public function testMatchWithoutMapAndRecordingIsStored(): void
    {
        // The operator may have switched recording off by mistake: still a match.
        $report = $this->report();

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        $receipt = $this->entityManager->getRepository(MatchReportEntity::class)->findOneBy(['reportId' => $report['id']]);
        self::assertInstanceOf(MatchReportEntity::class, $receipt);
        self::assertNull($receipt->map);
        self::assertNull($receipt->recording);
        self::assertNull($receipt->match?->map);
    }

    public function testTheMatchGetsTheNameOfTheMapAndTheReceiptWhatWasSent(): void
    {
        $report = $this->report(['map' => 'maps/hix.bzw']);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        $receipt = $this->entityManager->getRepository(MatchReportEntity::class)->findOneBy(['reportId' => $report['id']]);
        self::assertSame(['maps/hix.bzw', 'hix'], [$receipt?->map, $receipt?->match?->map]);
    }

    /** Signed in or not; the address of the sender is nobody's business. */
    public function testEveryoneSeesTheMapAndTheRecordingOnTheMatchPage(): void
    {
        $this->client->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        $this->postJson(self::PATH, $this->report(['map' => 'hix', 'recording' => '20260901-1800-official.rec']), $this->token);
        $matchId = $this->json()['match_id'];

        $page = $this->client->request('GET', sprintf('/matches/%d/show', $matchId));

        self::assertResponseIsSuccessful();
        self::assertSame('Map: hix', $page->filter('.match-head__map')->text());
        self::assertSame('Server: ' . $this->server->name, $page->filter('.match-head__server')->text());
        self::assertSame(sprintf('Recording on %s: 20260901-1800-official.rec', $this->server->name), $page->filter('.match-note')->last()->text());
        self::assertStringNotContainsString('203.0.113.7', (string) $this->client->getResponse()->getContent());
    }

    /** A referee may correct where it was played; the file stays where it was recorded. */
    public function testACorrectedServerDoesNotMoveTheRecording(): void
    {
        $this->postJson(self::PATH, $this->report(['recording' => 'a.rec']), $this->token);
        $matchId = $this->json()['match_id'];
        $match = $this->entityManager->find(MatchEntity::class, $matchId);
        $other = $this->persistServer();
        $match->server = $other;
        $this->entityManager->flush();

        $page = $this->client->request('GET', sprintf('/matches/%d/show', $matchId));

        self::assertSame('Server: ' . $other->name, $page->filter('.match-head__server')->text());
        self::assertSame(sprintf('Recording on %s: a.rec', $this->server->name), $page->filter('.match-note')->last()->text());
    }

    public function testADeletedServerLeavesTheMatchWithoutOne(): void
    {
        $this->postJson(self::PATH, $this->report(['recording' => 'a.rec']), $this->token);
        $matchId = $this->json()['match_id'];
        $this->entityManager->clear();
        $this->entityManager->remove($this->entityManager->find(ServerEntity::class, $this->server->id));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $page = $this->client->request('GET', sprintf('/matches/%d/show', $matchId));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('.match-head__server'));
        self::assertSame('Recording on the game server: a.rec', $page->filter('.match-note')->last()->text());
    }

    /** One query per server would slow the list with every server of the league. */
    public function testTheMatchListAsksNothingAboutServers(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);
        $matchId = $this->json()['match_id'];
        $queries = function (): int {
            $this->entityManager->clear();
            $holder = static::getContainer()->get('doctrine.debug_data_holder');
            $holder->reset();
            $this->client->request('GET', '/matches');
            self::assertResponseIsSuccessful();

            return count($holder->getData()['default']);
        };
        $with = $queries();
        $this->entityManager->find(MatchEntity::class, $matchId)->server = null;
        $this->entityManager->flush();

        self::assertSame($queries(), $with);
    }

    public function testARepeatedReportKeepsTheCorrectedMap(): void
    {
        $report = $this->report(['map' => 'maps/hix.bzw']);
        $this->postJson(self::PATH, $report, $this->token);
        $matchId = $this->json()['match_id'];
        $match = $this->entityManager->find(MatchEntity::class, $matchId);
        self::assertInstanceOf(MatchEntity::class, $match);
        $match->map = 'Two Castles';
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Two Castles', $this->storedMatch($matchId)->map);
    }

    public function testSameIdWithOtherContentIsRefused(): void
    {
        // A second report must never be answered with the first one's match.
        $report = $this->report();
        $this->postJson(self::PATH, $report, $this->token);
        $matchId = $this->json()['match_id'];
        $matches = $this->entityManager->getRepository(MatchEntity::class)->count([]);
        $changed = $report;
        $changed['teams'][0]['score'] = 9;

        $this->postJson(self::PATH, $changed, $this->token);

        self::assertResponseStatusCodeSame(409);
        $data = $this->json();
        self::assertSame('error', $data['status']);
        self::assertSame('report_conflict', $data['code']);
        self::assertSame(3, $this->resultOf($this->storedMatch($matchId), $this->teamA)->score);
        self::assertSame($matches, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testReportOfADeletedMatchIsNotStoredAgain(): void
    {
        // An admin deleted the match. A repeat that was still waiting on the game
        // server must not bring it back.
        $report = $this->report();
        $this->postJson(self::PATH, $report, $this->token);
        $match = $this->entityManager->find(MatchEntity::class, $this->json()['match_id']);
        self::assertInstanceOf(MatchEntity::class, $match);
        $this->entityManager->remove($match);
        $this->entityManager->flush();
        $this->entityManager->clear();
        $matches = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(410);
        self::assertSame('match_deleted', $this->json()['code']);
        self::assertSame($matches, $this->entityManager->getRepository(MatchEntity::class)->count([]));
        self::assertCount(1, $this->entityManager->getRepository(MatchReportEntity::class)->findBy(['reportId' => $report['id']]));
    }

    public function testAnswerKeepsTheOrderOfTheRequest(): void
    {
        $report = $this->report();
        $report['teams'] = array_reverse($report['teams']);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([$this->teamB->id, $this->teamA->id], array_column($this->json()['teams'], 'team_id'));

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$this->teamB->id, $this->teamA->id], array_column($this->json()['teams'], 'team_id'));
    }

    public function testASideWithoutALeagueTeamIsStoredAndOnlyThePlayersAreRated(): void
    {
        $this->postJson(self::PATH, $this->reportOfAColor(), $this->token);

        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertSame([
            ['team_id' => null, 'team_name' => null, 'score' => 3, 'old_rating' => null, 'new_rating' => null],
            ['team_id' => $this->teamB->id, 'team_name' => $this->teamB->name, 'score' => 1, 'old_rating' => null, 'new_rating' => null],
        ], $data['teams']);
        $red = $this->storedMatch($data['match_id'])->results->first();
        self::assertSame([null, 'red'], [$red->team, $red->teamColor]);
        self::assertEqualsCanonicalizing($this->bzidsA, $this->bzidsOf($red));
        foreach ($red->participations as $participation) {
            self::assertGreaterThan($participation->oldRating, $participation->newRating);
        }

        $this->client->request('GET', sprintf('/matches/%d/show', $data['match_id']));
        self::assertSelectorTextSame('h1', sprintf('Red beat %s 3–1', $this->teamB->name));
    }

    public function testARepeatedReportOfAColorStoresNoSecondMatch(): void
    {
        $report = $this->reportOfAColor();
        $this->postJson(self::PATH, $report, $this->token);
        $matchId = $this->json()['match_id'];
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$matchId, true], [$this->json()['match_id'], $this->json()['duplicate']]);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testAColorAgainstAColorIsStoredAsAFunMatchOnly(): void
    {
        $report = $this->reportOfAColor();
        $report['teams'][1]['team_id'] = null;

        $this->postJson(self::PATH, $report, $this->token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('An official match needs at least one league team.', $this->json()['errors'][0]['message']);

        $this->postJson(self::PATH, ['type' => 'fun'] + $report, $this->token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([null, null], array_column($this->json()['teams'], 'team_id'));
    }

    public function testALateReportOfAColorTellsTheLeagueTeamOnly(): void
    {
        $this->postJson(self::PATH, ['started_at' => '2026-08-30T18:00:03Z'] + $this->reportOfAColor(), $this->token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([sprintf('Match reported late: Red 3, %s 1', $this->teamB->name)], $this->inboxSubjectsOf($this->bzidsB[0]));
        self::assertSame([], $this->inboxSubjectsOf($this->bzidsA[0]));
    }

    public function testLongMatchKeepsItsHours(): void
    {
        $this->postJson(self::PATH, $this->report(['duration_seconds' => 5400]), $this->token);

        $match = $this->storedMatch($this->json()['match_id']);
        self::assertSame([1, 30, 0], [$match->duration->h, $match->duration->i, $match->duration->s]);
    }

    public function testPlayerWhoTookTheNameOfTheTechnicalUserDoesNotBlockReports(): void
    {
        // Names come from the forum the players log in with; nothing reserves this one.
        $player = $this->persistPlayer($this->uniqueBzid());
        $player->username = MatchReportService::API_USER_NAME;
        $this->entityManager->flush();

        $this->postJson(self::PATH, $this->report(), $this->token);

        self::assertResponseStatusCodeSame(201);
        $enteredBy = $this->storedMatch($this->json()['match_id'])->createdBy;
        self::assertSame(MatchReportService::API_USER_BZID, $enteredBy->bzbbId);
        self::assertNotSame($player->id, $enteredBy->id);
    }

    public function testRatingGoesOnFromTheLastRatedMatchAfterAMatchOfThreeTeams(): void
    {
        // A beats B and stands at 1225. A match of three teams is not rated. It must
        // not wipe what the teams had: the next match starts where the last rated one ended.
        $this->postJson(self::PATH, $this->report(['started_at' => '2026-09-01T16:00:00Z']), $this->token);
        $teamC = $this->persistTeam([$this->uniqueBzid()]);
        $threeSides = $this->report(['id' => self::uuid(), 'started_at' => '2026-09-01T17:00:00Z']);
        $threeSides['teams'][] = ['color' => 'blue', 'team_id' => $teamC->id, 'score' => 2, 'players' => []];
        $this->postJson(self::PATH, $threeSides, $this->token);
        self::assertResponseStatusCodeSame(201);

        $this->postJson(self::PATH, $this->report(['id' => self::uuid()]), $this->token);

        self::assertResponseStatusCodeSame(201);
        $teams = $this->json()['teams'];
        self::assertSame([1225, 1175], array_column($teams, 'old_rating'));
    }

    public function testMatchOfThreeTeamsIsStoredButNotRated(): void
    {
        $teamC = $this->persistTeam([$this->uniqueBzid()]);
        $report = $this->report();
        $report['teams'][] = ['color' => 'blue', 'team_id' => $teamC->id, 'score' => 2, 'players' => []];

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        $match = $this->storedMatch($data['match_id']);
        self::assertCount(3, $match->results);
        self::assertSame(2, $this->resultOf($match, $teamC)->score);
        self::assertSame([null, null, null], array_column($data['teams'], 'new_rating'));
    }

    public function testUnknownPlayerIsLeftOutWithAWarning(): void
    {
        // The match was played: one unknown player must not cost the teams their result.
        $stranger = $this->uniqueBzid();
        $report = $this->report();
        $report['teams'][0]['players'][] = ['bzid' => $stranger, 'callsign' => 'Mallory'];

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        $data = $this->json();
        self::assertSame([[
            'code' => 'unknown_player',
            'color' => 'red',
            'bzid' => $stranger,
            'callsign' => 'Mallory',
            'message' => 'Mallory has no account on the league website and was not recorded.',
        ]], $data['warnings']);
        self::assertEqualsCanonicalizing($this->bzidsA, $this->bzidsOf($this->resultOf($this->storedMatch($data['match_id']), $this->teamA)));
    }

    public function testRepeatedReportGetsItsWarningsAgain(): void
    {
        // A server repeats a report because the first answer never arrived. The
        // repeat is then its only chance to learn that a player was left out.
        $report = $this->report();
        $report['teams'][0]['players'][] = ['bzid' => $this->uniqueBzid(), 'callsign' => 'Mallory'];
        $this->postJson(self::PATH, $report, $this->token);
        $first = $this->json();
        self::assertCount(1, $first['warnings']);
        $this->entityManager->clear();

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($first['warnings'], $this->json()['warnings']);
    }

    public function testPlayerNamedTwiceOnOneSideIsRecordedOnce(): void
    {
        $report = $this->report();
        $report['teams'][0]['players'][] = $report['teams'][0]['players'][0];

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(201);
        self::assertCount(2, $this->resultOf($this->storedMatch($this->json()['match_id']), $this->teamA)->participations);
    }

    public function testPlayerOnTwoSidesIsRefused(): void
    {
        $report = $this->report();
        $report['teams'][1]['players'][] = $report['teams'][0]['players'][0];
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('validation_failed', $data['code']);
        self::assertSame('teams[1].players[2].bzid', $data['errors'][0]['field']);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testReportOfAMatchThatEndedMoreThanSevenDaysAgoIsRefused(): void
    {
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $this->report(['started_at' => '2026-08-24T18:00:03Z']), $this->token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('validation_failed', $data['code']);
        self::assertSame(['invalid_field', 'started_at'], [$data['errors'][0]['code'], $data['errors'][0]['field']]);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testReportOfAMatchFromSixDaysAgoIsStored(): void
    {
        $this->postJson(self::PATH, $this->report(['started_at' => '2026-08-26T18:00:03Z']), $this->token);

        self::assertResponseStatusCodeSame(201);
    }

    public function testStoredReportCanBeRepeatedWhenItHasGrownOld(): void
    {
        // The server may get its first answer weeks late; the match is there all the same.
        $report = $this->report();
        $this->postJson(self::PATH, $report, $this->token);
        static::mockTime('2026-09-20 20:00:00 UTC');

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->json()['duplicate']);
    }

    public function testLateReportTellsEveryMemberOfBothTeams(): void
    {
        // A game server reports right after the match. Two days later is suspicious,
        // and the teams are the ones who know whether the match was played like that.
        $this->postJson(self::PATH, $this->report(['started_at' => '2026-08-30T18:00:03Z']), $this->token);

        self::assertResponseStatusCodeSame(201);
        foreach ([...$this->bzidsA, ...$this->bzidsB] as $bzid) {
            self::assertSame([sprintf('Match reported late: %s 3, %s 1', $this->teamA->name, $this->teamB->name)], $this->inboxSubjectsOf($bzid));
        }
    }

    public function testLateReportIsSentByTheUserWhoEnteredTheMatch(): void
    {
        $this->postJson(self::PATH, $this->report(['started_at' => '2026-08-30T18:00:03Z']), $this->token);

        self::assertSame(MatchReportService::API_USER_BZID, $this->inboxOf($this->bzidsA[0])[0]->message->sender->bzbbId);
    }

    public function testLateReportLinksToTheMatch(): void
    {
        $this->postJson(self::PATH, $this->report(['started_at' => '2026-08-30T18:00:03Z']), $this->token);

        self::assertStringContainsString($this->json()['url'], $this->inboxOf($this->bzidsA[0])[0]->message->content);
    }

    public function testReportRightAfterTheMatchTellsNobody(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $this->inboxSubjectsOf($this->bzidsA[0]));
    }

    public function testRepeatedLateReportTellsTheTeamsOnce(): void
    {
        $report = $this->report(['started_at' => '2026-08-30T18:00:03Z']);
        $this->postJson(self::PATH, $report, $this->token);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $this->inboxSubjectsOf($this->bzidsA[0]));
    }

    public function testRefusedOldReportTellsEveryMemberOfBothTeams(): void
    {
        // A refused match must not vanish without a trace: the players played it.
        $this->postJson(self::PATH, $this->report(['started_at' => '2026-08-24T18:00:03Z']), $this->token);

        self::assertResponseStatusCodeSame(422);
        foreach ([...$this->bzidsA, ...$this->bzidsB] as $bzid) {
            self::assertSame([sprintf('Match not stored: %s 3, %s 1', $this->teamA->name, $this->teamB->name)], $this->inboxSubjectsOf($bzid));
        }
    }

    public function testRefusedOldReportWithAnUnknownTeamTellsNobody(): void
    {
        // Without its teams, the website does not know whom the report is about.
        $report = $this->report(['started_at' => '2026-08-24T18:00:03Z']);
        $report['teams'][1]['team_id'] = 2_000_000_000;

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->inboxSubjectsOf($this->bzidsA[0]));
    }

    public function testUnknownTeamIsRefused(): void
    {
        $report = $this->report();
        $report['teams'][1]['team_id'] = 2_000_000_000;
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('validation_failed', $data['code']);
        self::assertSame('teams[1].team_id', $data['errors'][0]['field']);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testInvalidReportStoresNothing(): void
    {
        $report = $this->report();
        $report['teams'][0]['score'] = -1;
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $report, $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('teams[0].score', $this->json()['errors'][0]['field']);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testReportWithoutTokenStoresNothing(): void
    {
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, $this->report(), null);

        self::assertResponseStatusCodeSame(401);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }

    public function testReportedMatchHasItsPageOnTheWebsite(): void
    {
        $this->postJson(self::PATH, $this->report(), $this->token);
        $matchId = $this->json()['match_id'];

        $crawler = $this->client->request('GET', sprintf('/matches/%d/show', $matchId));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($this->teamA->name, $crawler->text());
        self::assertStringContainsString(MatchReportService::API_USER_NAME, $crawler->text());
    }

    public function testDocumentedExamplesAreAccepted(): void
    {
        // The example files are the contract the game server plugin is built against.
        // The examples carry their own date.
        static::mockTime('2026-10-03 19:00:00 UTC');
        $lineup = json_decode((string) file_get_contents(self::FIXTURES . 'lineup-request.json'), true, flags: JSON_THROW_ON_ERROR);
        $report = json_decode((string) file_get_contents(self::FIXTURES . 'report-request.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($lineup['teams'] as $index => $side) {
            $team = $this->persistTeam(array_column($side['players'], 'bzid'));
            $report['teams'][$index]['team_id'] = $team->id;
        }

        $this->postJson('/api/v1/matches/lineup', $lineup, $this->token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(array_column($report['teams'], 'team_id'), array_column($this->json()['teams'], 'team_id'));

        $this->postJson(self::PATH, $report, $this->token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $this->json()['warnings']);
    }

    /**
     * A valid report of a 30-minute official match: team A (red) beats team B (green) 3:1.
     * It was played weeks ago, so no test depends on the time of day it runs at.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function report(array $overrides = []): array
    {
        return $overrides + [
            'id' => self::uuid(),
            'type' => 'official',
            'started_at' => '2026-09-01T18:00:03Z',
            'duration_seconds' => 1800,
            'teams' => [
                [
                    'color' => 'red',
                    'team_id' => $this->teamA->id,
                    'score' => 3,
                    'players' => array_map(static fn(string $bzid): array => ['bzid' => $bzid, 'callsign' => 'A' . $bzid], $this->bzidsA),
                ],
                [
                    'color' => 'green',
                    'team_id' => $this->teamB->id,
                    'score' => 1,
                    'players' => array_map(static fn(string $bzid): array => ['bzid' => $bzid, 'callsign' => 'B' . $bzid], $this->bzidsB),
                ],
            ],
        ];
    }

    /**
     * The report above with red as a plain color.
     *
     * @return array<string, mixed>
     */
    private function reportOfAColor(): array
    {
        $report = $this->report();
        $report['teams'][0]['team_id'] = null;

        return $report;
    }

    /**
     * @return list<MessageRecipientEntity> the messages in the inbox of the player with this BZID
     */
    private function inboxOf(string $bzid): array
    {
        $player = $this->entityManager->getRepository(UserEntity::class)->findOneBy(['bzbbId' => $bzid]);

        return $this->entityManager->getRepository(MessageRecipientEntity::class)->findBy(
            ['user' => $player, 'folder' => MessageFolderEnum::INBOX],
            ['id' => 'ASC'],
        );
    }

    /**
     * @return list<string>
     */
    private function inboxSubjectsOf(string $bzid): array
    {
        return array_map(static fn(MessageRecipientEntity $copy): string => $copy->message->subject, $this->inboxOf($bzid));
    }

    private static function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));

        return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
    }

    private function storedMatch(int $id): MatchEntity
    {
        // Read it back from the database, not from the objects the request left behind.
        $this->entityManager->clear();
        $match = $this->entityManager->find(MatchEntity::class, $id);
        self::assertInstanceOf(MatchEntity::class, $match);

        return $match;
    }

    private function resultOf(MatchEntity $match, TeamEntity $team): MatchResultEntity
    {
        foreach ($match->results as $result) {
            if ($result->team?->id === $team->id) {
                return $result;
            }
        }

        self::fail(sprintf('The match has no result for team %s.', $team->name));
    }

    /**
     * @return list<string>
     */
    private function bzidsOf(MatchResultEntity $result): array
    {
        return array_map(static fn(UserEntity $player): string => (string) $player->bzbbId, $result->getParticipants());
    }
}
