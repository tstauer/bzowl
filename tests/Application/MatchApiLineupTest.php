<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\UserBanEntity;
use DateTimeImmutable;

/**
 * POST /api/v1/matches/lineup: before the countdown, a game server asks which
 * league teams its players belong to. Nothing is stored.
 */
final class MatchApiLineupTest extends MatchApiTestCase
{
    private const string PATH = '/api/v1/matches/lineup';

    public function testLineupOfTwoTeamsIsAccepted(): void
    {
        [, $token] = $this->persistServerWithToken();
        [$a1, $a2, $b1] = [$this->uniqueBzid(), $this->uniqueBzid(), $this->uniqueBzid()];
        $teamA = $this->persistTeam([$a1, $a2]);
        $teamB = $this->persistTeam([$b1]);

        $this->postJson(self::PATH, [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => $a1, 'callsign' => 'Alice'], ['bzid' => $a2, 'callsign' => 'Anna']]],
                ['color' => 'green', 'players' => [['bzid' => $b1, 'callsign' => 'Bob']]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            'status' => 'ok',
            'teams' => [
                ['color' => 'red', 'team_id' => $teamA->id, 'team_name' => $teamA->name],
                ['color' => 'green', 'team_id' => $teamB->id, 'team_name' => $teamB->name],
            ],
            // The league's shortest match: the game server needs it for matches that end early.
            'rules' => ['min_duration_seconds' => 900, 'max_report_age_seconds' => 604800],
        ], $this->json());
    }

    public function testColourAgainstTeamIsAnOfficialLineup(): void
    {
        // "Red" (players of two teams) against a league team.
        [, $token] = $this->persistServerWithToken();
        [$a1, $b1, $c1] = [$this->uniqueBzid(), $this->uniqueBzid(), $this->uniqueBzid()];
        $this->persistTeam([$a1]);
        $this->persistTeam([$b1]);
        $teamC = $this->persistTeam([$c1]);

        $this->postJson(self::PATH, [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => $a1, 'callsign' => 'Alice'], ['bzid' => $b1, 'callsign' => 'Bob']]],
                ['color' => 'green', 'players' => [['bzid' => $c1, 'callsign' => 'Carol']]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            ['color' => 'red', 'team_id' => null, 'team_name' => null],
            ['color' => 'green', 'team_id' => $teamC->id, 'team_name' => $teamC->name],
        ], $this->json()['teams']);
    }

    public function testBannedPlayerStopsTheLineupWithReasonAndEnd(): void
    {
        [, $token] = $this->persistServerWithToken();
        [$a1, $b1] = [$this->uniqueBzid(), $this->uniqueBzid()];
        $teamA = $this->persistTeam([$a1]);
        $this->persistTeam([$b1]);
        $this->entityManager->persist(new UserBanEntity($teamA->members->first(), 'Left three official matches early.', null,
            new DateTimeImmutable('2026-08-30 UTC'), new DateTimeImmutable('2026-09-15 00:00:00 UTC')));
        $this->entityManager->flush();

        $this->postJson(self::PATH, [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => $a1, 'callsign' => 'Mallory']]],
                ['color' => 'green', 'players' => [['bzid' => $b1, 'callsign' => 'Bob']]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('lineup_rejected', $this->json()['code']);
        self::assertSame([[
            'code' => 'banned_player',
            'color' => 'red',
            'bzid' => $a1,
            'callsign' => 'Mallory',
            'message' => 'Mallory is banned from league matches until 15 Sep 2026, 00:00 UTC: Left three official matches early.',
            'reason' => 'Left three official matches early.',
            'ends_at' => '2026-09-15T00:00:00Z',
        ]], $this->json()['errors']);
    }

    public function testOfficialLineupWithoutAnyLeagueTeamIsRejected(): void
    {
        [, $token] = $this->persistServerWithToken();
        $loner1 = $this->uniqueBzid();
        $loner2 = $this->uniqueBzid();
        $this->persistPlayer($loner1);
        $this->persistPlayer($loner2);

        $this->postJson(self::PATH, [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => $loner1]]],
                ['color' => 'green', 'players' => [['bzid' => $loner2]]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('lineup_rejected', $data['code']);
        self::assertSame(['no_league_team'], array_column($data['errors'], 'code'));
    }

    public function testFunLineupCanBeColourAgainstColour(): void
    {
        [, $token] = $this->persistServerWithToken();
        $loner1 = $this->uniqueBzid();
        $loner2 = $this->uniqueBzid();
        $this->persistPlayer($loner1);
        $this->persistPlayer($loner2);

        $this->postJson(self::PATH, [
            'type' => 'fun',
            'teams' => [
                ['color' => 'blue', 'players' => [['bzid' => $loner1]]],
                ['color' => 'purple', 'players' => [['bzid' => $loner2]]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            ['color' => 'blue', 'team_id' => null, 'team_name' => null],
            ['color' => 'purple', 'team_id' => null, 'team_name' => null],
        ], $this->json()['teams']);
    }

    public function testRejectedLineupSaysWhatToFix(): void
    {
        [, $token] = $this->persistServerWithToken();
        [$a1, $b1, $stranger] = [$this->uniqueBzid(), $this->uniqueBzid(), $this->uniqueBzid()];
        $this->persistTeam([$a1]);
        $this->persistTeam([$b1]);

        $this->postJson(self::PATH, [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => $a1, 'callsign' => 'Alice']]],
                ['color' => 'green', 'players' => [['bzid' => $b1, 'callsign' => 'Bob'], ['bzid' => $stranger, 'callsign' => 'Mallory']]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('error', $data['status']);
        self::assertSame('lineup_rejected', $data['code']);
        self::assertNotSame('', $data['message']);
        self::assertSame([[
            'code' => 'unknown_player',
            'color' => 'green',
            'bzid' => $stranger,
            'callsign' => 'Mallory',
            'message' => 'Mallory has no account on the league website.',
        ]], $data['errors']);
    }

    public function testInvalidRequestNamesTheFields(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson(self::PATH, ['type' => 'official', 'teams' => [['color' => 'red']]], $token);

        self::assertResponseStatusCodeSame(422);
        $data = $this->json();
        self::assertSame('validation_failed', $data['code']);
        self::assertContains('teams', array_column($data['errors'], 'field'));
        // The same shape as every other list of problems: a code and a message.
        self::assertSame(['invalid_field'], array_unique(array_column($data['errors'], 'code')));
    }

    public function testBodyThatIsNotJsonIsRefused(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson(self::PATH, 'type=official', $token);

        self::assertResponseStatusCodeSame(400);
        $data = $this->json();
        self::assertSame('malformed_json', $data['code']);
        self::assertArrayNotHasKey('errors', $data);
    }

    public function testCheckingALineupStoresNoMatch(): void
    {
        [, $token] = $this->persistServerWithToken();
        [$a1, $b1] = [$this->uniqueBzid(), $this->uniqueBzid()];
        $this->persistTeam([$a1]);
        $this->persistTeam([$b1]);
        $before = $this->entityManager->getRepository(MatchEntity::class)->count([]);

        $this->postJson(self::PATH, [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => $a1]]],
                ['color' => 'green', 'players' => [['bzid' => $b1]]],
            ],
        ], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($before, $this->entityManager->getRepository(MatchEntity::class)->count([]));
    }
}
