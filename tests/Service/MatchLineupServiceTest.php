<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\MatchApi\LineupData;
use App\Dto\MatchApi\LineupTeamData;
use App\Dto\MatchApi\PlayerData;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Exception\MatchApiException;
use App\Repository\UserBanRepository;
use App\Repository\UserRepository;
use App\Service\MatchLineupService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Which league team stands on which colour. Players choose their colour on the
 * game server; the server asks before the countdown, so nobody gets a surprise
 * after the match.
 *
 * A colour is a league team when all its players are members of the same team.
 * In every other case the side is the plain colour, without a team.
 */
final class MatchLineupServiceTest extends TestCase
{
    /** @var array<string, UserEntity> BZID => player the website knows */
    private array $players = [];

    private const string NOW = '2026-09-27 18:00:00 UTC';

    /** @var list<UserBanEntity> every ban, running or not */
    private array $bans = [];

    public function testEachColourIsTheTeamOfItsPlayers(): void
    {
        $ducks = $this->team(1, 'Ducks', ['10', '11']);
        $owls = $this->team(2, 'Owls', ['20', '21']);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['10', '11'], 'green' => ['20', '21']]));

        self::assertCount(2, $resolved);
        self::assertSame('red', $resolved[0]->color);
        self::assertSame($ducks, $resolved[0]->team);
        self::assertSame('green', $resolved[1]->color);
        self::assertSame($owls, $resolved[1]->team);
    }

    public function testNotEveryTeamMemberHasToPlay(): void
    {
        $ducks = $this->team(1, 'Ducks', ['10', '11', '12']);
        $this->team(2, 'Owls', ['20']);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['12'], 'green' => ['20']]));

        self::assertSame($ducks, $resolved[0]->team);
    }

    public function testSidesKeepTheOrderOfTheRequest(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);
        $this->team(3, 'Hawks', ['30']);

        $resolved = $this->service()->resolve($this->lineup(['purple' => ['30'], 'red' => ['10'], 'blue' => ['20']]));

        self::assertSame(['purple', 'red', 'blue'], array_map(static fn($side) => $side->color, $resolved));
        self::assertSame(['Hawks', 'Ducks', 'Owls'], array_map(static fn($side) => $side->team->name, $resolved));
    }

    public function testColourWithPlayersOfTwoTeamsIsAPlainColour(): void
    {
        // "Red" against a league team: a mixed side is a side all the same.
        $this->team(1, 'Ducks', ['10']);
        $owls = $this->team(2, 'Owls', ['20']);
        $this->team(3, 'Hawks', ['30']);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['10', '30'], 'green' => ['20']]));

        self::assertSame('red', $resolved[0]->color);
        self::assertNull($resolved[0]->team);
        self::assertSame($owls, $resolved[1]->team);
    }

    public function testSingleGuestTurnsATeamIntoAPlainColour(): void
    {
        $this->team(1, 'Ducks', ['10', '11', '12']);
        $this->team(2, 'Owls', ['20']);
        $this->team(3, 'Hawks', ['30']);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['10', '11', '12', '30'], 'green' => ['20']]));

        self::assertNull($resolved[0]->team);
    }

    public function testPlayerWithoutTeamMakesTheSideAPlainColour(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $owls = $this->team(2, 'Owls', ['20']);
        $this->player('30', null);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['10', '30'], 'green' => ['20']]));

        self::assertNull($resolved[0]->team);
        self::assertSame($owls, $resolved[1]->team);
    }

    public function testSideOfPlayersWithoutAnyTeamIsAPlainColour(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->player('30', null);
        $this->player('31', null);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['30', '31'], 'green' => ['10']]));

        self::assertNull($resolved[0]->team);
    }

    public function testOfficialMatchNeedsAtLeastOneLeagueTeam(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);
        $this->team(3, 'Hawks', ['30', '31']);

        $errors = $this->rejection($this->lineup(['red' => ['10', '30'], 'green' => ['20', '31']]));

        self::assertSame([[
            'code' => 'no_league_team',
            'message' => 'An official match needs at least one league team. No side is a league team.',
        ]], $errors);
    }

    public function testOfficialMatchOfThreeSidesNeedsOnlyOneLeagueTeam(): void
    {
        $ducks = $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);
        $this->team(3, 'Hawks', ['30']);
        $this->player('40', null);
        $this->player('41', null);

        $resolved = $this->service()->resolve(
            $this->lineup(['red' => ['10'], 'green' => ['20', '40'], 'blue' => ['30', '41']]),
        );

        self::assertSame($ducks, $resolved[0]->team);
        self::assertNull($resolved[1]->team);
        self::assertNull($resolved[2]->team);
    }

    public function testFunMatchCanBeColourAgainstColour(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);
        $this->team(3, 'Hawks', ['30', '31']);

        $resolved = $this->service()->resolve(
            $this->lineup(['red' => ['10', '30'], 'green' => ['20', '31']], MatchTypeEnum::FUN),
        );

        self::assertSame([null, null], array_map(static fn($side) => $side->team, $resolved));
    }

    public function testPlayerWithoutAccountIsNamed(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);

        $errors = $this->rejection($this->lineup(['red' => ['10', '99'], 'green' => ['20']]));

        self::assertSame([[
            'code' => 'unknown_player',
            'color' => 'red',
            'bzid' => '99',
            'callsign' => 'callsign-99',
            'message' => 'callsign-99 has no account on the league website.',
        ]], $errors);
    }

    public function testPlayerWithoutAccountStopsAFunMatchOfPlainColoursToo(): void
    {
        // Every player of a match can be recorded, whatever kind of side they stand on.
        $this->player('30', null);
        $this->player('31', null);

        $errors = $this->rejection($this->lineup(['red' => ['30', '99'], 'green' => ['31']], MatchTypeEnum::FUN));

        self::assertSame(['unknown_player'], array_column($errors, 'code'));
    }

    /** A team trains: its name would not tell the two sides apart. */
    public function testATeamCanTrainAgainstItselfInAFunMatch(): void
    {
        $this->team(1, 'Ducks', ['10', '11']);

        $resolved = $this->service()->resolve($this->lineup(['red' => ['10'], 'green' => ['11']], MatchTypeEnum::FUN));

        self::assertSame([['red', null], ['green', null]], array_map(static fn($side) => [$side->color, $side->team], $resolved));
    }

    public function testAThirdSideKeepsItsTeamWhileAnotherTeamTrains(): void
    {
        $this->team(1, 'Ducks', ['10', '11']);
        $owls = $this->team(2, 'Owls', ['20']);

        $resolved = $this->service()->resolve(
            $this->lineup(['red' => ['10'], 'green' => ['20'], 'blue' => ['11']], MatchTypeEnum::FUN),
        );

        self::assertSame([null, $owls, null], array_map(static fn($side) => $side->team, $resolved));
    }

    public function testTeamCannotPlayAnOfficialMatchAgainstItself(): void
    {
        $this->team(1, 'Ducks', ['10', '11']);

        $errors = $this->rejection($this->lineup(['red' => ['10'], 'green' => ['11']]));

        self::assertCount(1, $errors);
        self::assertSame('same_team', $errors[0]['code']);
        self::assertSame('green', $errors[0]['color']);
        self::assertStringContainsString('Ducks', $errors[0]['message']);
    }

    public function testPlayerListedTwiceIsRefused(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);

        $errors = $this->rejection($this->lineup(['red' => ['10'], 'green' => ['20', '10']]));

        self::assertSame('duplicate_player', $errors[0]['code']);
        self::assertSame('green', $errors[0]['color']);
        self::assertSame('10', $errors[0]['bzid']);
    }

    public function testAllProblemsAreReportedTogether(): void
    {
        // Players fix a lineup once, not one message at a time.
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);

        $errors = $this->rejection($this->lineup(['red' => ['10', '98'], 'green' => ['20', '10', '99']]));

        self::assertSame(['unknown_player', 'duplicate_player', 'unknown_player'], array_column($errors, 'code'));
    }

    public function testMissingLeagueTeamIsNotBlamedWhilePlayersAreUnknown(): void
    {
        // Until every player is known, nobody can say which sides are league teams.
        $this->team(1, 'Ducks', ['10']);
        $this->team(3, 'Hawks', ['30']);

        $errors = $this->rejection($this->lineup(['red' => ['10', '30'], 'green' => ['99']]));

        self::assertSame(['unknown_player'], array_column($errors, 'code'));
    }

    public function testBannedPlayerIsRefusedWithTheReasonAndTheEnd(): void
    {
        $this->team(1, 'Ducks', ['10', '11']);
        $this->team(2, 'Owls', ['20']);
        $this->ban('11', 'Left three official matches early.', '2026-10-26 00:00:00 UTC');

        $errors = $this->rejection($this->lineup(['red' => ['10', '11'], 'green' => ['20']]));

        self::assertSame([[
            'code' => 'banned_player',
            'color' => 'red',
            'bzid' => '11',
            'callsign' => 'callsign-11',
            'message' => 'callsign-11 is banned from league matches until 26 Oct 2026, 00:00 UTC: Left three official matches early.',
            'reason' => 'Left three official matches early.',
            'ends_at' => '2026-10-26T00:00:00Z',
        ]], $errors);
    }

    public function testABanWithoutAnEndSaysSo(): void
    {
        $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);
        $this->ban('20', 'Abusive chat.', null);

        $errors = $this->rejection($this->lineup(['red' => ['10'], 'green' => ['20']], MatchTypeEnum::FUN));

        self::assertSame('callsign-20 is banned from league matches without an end: Abusive chat.', $errors[0]['message']);
        self::assertNull($errors[0]['ends_at']);
    }

    public function testABanThatEndedDoesNotStopTheMatch(): void
    {
        $ducks = $this->team(1, 'Ducks', ['10']);
        $this->team(2, 'Owls', ['20']);
        $this->ban('10', 'Left early.', '2026-09-27 18:00:00 UTC');

        $resolved = $this->service()->resolve($this->lineup(['red' => ['10'], 'green' => ['20']]));

        self::assertSame($ducks, $resolved[0]->team);
    }

    public function testEveryEntryHasACodeAndAMessage(): void
    {
        $this->team(1, 'Ducks', ['10', '11']);

        $errors = [
            ...$this->rejection($this->lineup(['red' => ['10', '99'], 'green' => ['11', '10']])),
            ...$this->rejection($this->lineup(['red' => ['10'], 'green' => ['11']])),
        ];

        self::assertNotSame([], $errors);
        foreach ($errors as $error) {
            self::assertArrayHasKey('code', $error);
            self::assertNotSame('', $error['message'] ?? '');
        }
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function rejection(LineupData $lineup): array
    {
        try {
            $this->service()->resolve($lineup);
        } catch (MatchApiException $exception) {
            self::assertSame('lineup_rejected', $exception->errorCode);
            self::assertSame(422, $exception->statusCode);

            return $exception->errors;
        }

        self::fail('The lineup should have been rejected.');
    }

    private function service(): MatchLineupService
    {
        $repository = $this->createStub(UserRepository::class);
        $repository->method('findBy')->willReturnCallback(
            fn(array $criteria): array => array_values(array_intersect_key($this->players, array_flip($criteria['bzbbId']))),
        );

        $bans = $this->createStub(UserBanRepository::class);
        $bans->method('findRunningByUsers')->willReturnCallback(function (array $users, DateTimeImmutable $now): array {
            $running = [];
            foreach ($this->bans as $ban) {
                if (in_array($ban->user, $users, true) && $ban->isRunning($now)) {
                    $running[(int) $ban->user->id] = $ban;
                }
            }

            return $running;
        });

        return new MatchLineupService($repository, $bans, new MockClock(self::NOW));
    }

    /**
     * @param array<string, list<string>> $bzidsByColor
     */
    private function lineup(array $bzidsByColor, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL): LineupData
    {
        $teams = [];
        foreach ($bzidsByColor as $color => $bzids) {
            $teams[] = new LineupTeamData($color, array_map(
                static fn(string $bzid): PlayerData => new PlayerData($bzid, 'callsign-' . $bzid),
                $bzids,
            ));
        }

        return new LineupData($type, $teams);
    }

    /**
     * @param list<string> $bzids
     */
    private function team(int $id, string $name, array $bzids): TeamEntity
    {
        $team = new TeamEntity();
        $team->id = $id;
        $team->name = $name;
        foreach ($bzids as $bzid) {
            $this->player($bzid, $team);
        }

        return $team;
    }

    private function ban(string $bzid, string $reason, ?string $endsAt): void
    {
        $this->bans[] = new UserBanEntity($this->players[$bzid], $reason, null, new DateTimeImmutable('2026-09-20 UTC'),
            $endsAt === null ? null : new DateTimeImmutable($endsAt));
    }

    private function player(string $bzid, ?TeamEntity $team): UserEntity
    {
        $player = new UserEntity();
        $player->id = (int) $bzid;
        $player->bzbbId = $bzid;
        $player->username = 'user-' . $bzid;
        $player->team = $team;

        return $this->players[$bzid] = $player;
    }
}
