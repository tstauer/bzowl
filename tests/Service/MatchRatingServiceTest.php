<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\MatchRatingService;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Rating application and chain replay. The EloCalculator math itself is pinned
 * in EloCalculatorTest; here we care about WHICH matches get rated, what they
 * are seeded with, and how edits propagate down the chain.
 *
 * Reference math with the default parameters (1200 / K=50 / 30 min full score):
 * equal ratings, decisive 30-minute match: prob 0.5, change 50 * 0.5 = 25.
 */
class MatchRatingServiceTest extends TestCase
{
    private const T0 = '2026-03-01 12:00:00';

    public function testNewOfficialMatchIsRatedAgainstDefaultRatings(): void
    {
        $match = $this->buildMatch(null, self::T0, [1 => 3, 2 => 1]);

        $this->buildService()->applyRatings($match);

        $this->assertSame(1200, $this->resultFor($match, 1)->oldRating);
        $this->assertSame(1225, $this->resultFor($match, 1)->newRating);
        $this->assertSame(1200, $this->resultFor($match, 2)->oldRating);
        $this->assertSame(1175, $this->resultFor($match, 2)->newRating);
    }

    /** One rule for the replay and for what the match list says after a deletion. */
    public function testOnlyAnOfficialMatchOfTwoTeamsRates(): void
    {
        self::assertTrue(MatchRatingService::rates($this->buildMatch(null, self::T0, [1 => 3, 2 => 1])));
        self::assertFalse(MatchRatingService::rates($this->buildMatch(null, self::T0, [1 => 3, 2 => 1], MatchTypeEnum::FUN)));
        self::assertFalse(MatchRatingService::rates($this->buildMatch(null, self::T0, [1 => 3, 2 => 1, 3 => 0])));
        self::assertFalse(MatchRatingService::rates($this->buildMatch(null, self::T0, [1 => 3])));
    }

    /** Players are rated against the other side's players, so both sides need some. */
    public function testATeamAgainstAColourRatesOnlyWithPlayersOnBothSides(): void
    {
        $match = $this->withoutTeam($this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10], 2 => [11]]), 2);
        self::assertTrue(MatchRatingService::rates($match));
        self::assertFalse(MatchRatingService::ratesTeams($match));

        self::assertFalse(MatchRatingService::rates($this->withoutTeam($this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10]]), 2)));
        self::assertFalse(MatchRatingService::rates($this->withoutTeam($this->buildMatch(null, self::T0, [1 => 3, 2 => 1]), 2)));
        self::assertTrue(MatchRatingService::ratesTeams($this->buildMatch(null, self::T0, [1 => 3, 2 => 1])));
        self::assertFalse(MatchRatingService::ratesTeams($this->buildMatch(null, self::T0, [1 => 3, 2 => 1], MatchTypeEnum::FUN)));
    }

    public function testATeamAgainstAColourRatesOnlyThePlayers(): void
    {
        $match = $this->withoutTeam($this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10], 2 => [11]]), 2);

        $this->buildService()->applyRatings($match);

        foreach ($match->results as $result) {
            $this->assertNull($result->oldRating);
            $this->assertNull($result->newRating);
        }
        $this->assertSame(1200, $this->participationFor($match, 10)->oldRating);
        $this->assertSame(1225, $this->participationFor($match, 10)->newRating);
        $this->assertSame(1200, $this->participationFor($match, 11)->oldRating);
        $this->assertSame(1175, $this->participationFor($match, 11)->newRating);
    }

    /** A second replay, e.g. after an edit elsewhere, changes nothing. */
    public function testReplayingATeamAgainstAColourGivesTheSamePlayerRatings(): void
    {
        $match = $this->withoutTeam($this->buildMatch(1, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10], 2 => [11]]), 2);
        $service = $this->buildService(window: [$match]);

        $service->replayFrom(new DateTimeImmutable(self::T0));
        $service->replayFrom(new DateTimeImmutable(self::T0));

        $this->assertSame(1225, $this->participationFor($match, 10)->newRating);
        $this->assertSame(1175, $this->participationFor($match, 11)->newRating);
    }

    public function testReplacingATeamByAColourClearsTheTeamRatingsAndHealsTheChain(): void
    {
        $edited = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10], 2 => [11]]);
        $later = $this->buildMatch(2, '2026-03-02 12:00:00', [1 => 5, 3 => 0]);
        $service = $this->buildService(window: [$edited, $later]);
        $service->replayFrom(new DateTimeImmutable(self::T0));
        $this->assertSame(1225, $this->resultFor($later, 1)->oldRating);

        $this->withoutTeam($edited, 2);
        $service->applyRatings($edited);

        foreach ($edited->results as $result) {
            $this->assertNull($result->oldRating);
            $this->assertNull($result->newRating);
        }
        $this->assertSame(1225, $this->participationFor($edited, 10)->newRating);
        $this->assertSame(1200, $this->resultFor($later, 1)->oldRating);
        $this->assertSame(1225, $this->resultFor($later, 1)->newRating);
    }

    public function testATeamAgainstAColourWithoutPlayersIsNotRated(): void
    {
        $match = $this->withoutTeam($this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10]]), 2);
        $this->participationFor($match, 10)->oldRating = 1300;
        $this->participationFor($match, 10)->newRating = 1310;

        $this->buildService()->applyRatings($match);

        $this->assertNull($this->resultFor($match, 1)->newRating);
        $this->assertNull($this->participationFor($match, 10)->oldRating);
        $this->assertNull($this->participationFor($match, 10)->newRating);
    }

    public function testFunMatchIsNeverRated(): void
    {
        $match = $this->buildMatch(null, self::T0, [1 => 3, 2 => 1], MatchTypeEnum::FUN);

        $this->buildService()->applyRatings($match);

        $this->assertNull($this->resultFor($match, 1)->oldRating);
        $this->assertNull($this->resultFor($match, 1)->newRating);
        $this->assertNull($this->resultFor($match, 2)->newRating);
    }

    public function testMidHistoryEditReRatesTheWholeChain(): void
    {
        // The edited match is part of the window the repository returns (identity
        // map); the service must rate it exactly once, from seeds before the window.
        $edited = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1]);
        $later = $this->buildMatch(2, '2026-03-02 12:00:00', [2 => 5, 3 => 0]);

        $this->buildService(window: [$edited, $later])->applyRatings($edited, new DateTimeImmutable(self::T0));

        // Edited match: team 1 goes 1200 -> 1225, team 2 goes 1200 -> 1175.
        $this->assertSame(1200, $this->resultFor($edited, 1)->oldRating);
        $this->assertSame(1225, $this->resultFor($edited, 1)->newRating);
        $this->assertSame(1175, $this->resultFor($edited, 2)->newRating);

        // The later match must build on the edited outcome: team 2 enters with
        // 1175, not the stale 1200. Team 3 is only indirectly affected (it never
        // played team 1) — propagation across teams is the point of the replay.
        // prob(1175 vs 1200) = 0.4641, change = round(50 * 0.5359) = 27.
        $this->assertSame(1175, $this->resultFor($later, 2)->oldRating);
        $this->assertSame(1202, $this->resultFor($later, 2)->newRating);
        $this->assertSame(1200, $this->resultFor($later, 3)->oldRating);
        $this->assertSame(1173, $this->resultFor($later, 3)->newRating);
    }

    public function testSwitchingAMatchToFunHealsTheChain(): void
    {
        $edited = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1], MatchTypeEnum::FUN);
        // Stale ratings from its official past must be cleared, not kept.
        $this->resultFor($edited, 1)->oldRating = 1200;
        $this->resultFor($edited, 1)->newRating = 1225;
        $later = $this->buildMatch(2, '2026-03-02 12:00:00', [2 => 5, 3 => 0]);

        $this->buildService(window: [$edited, $later])->applyRatings($edited, new DateTimeImmutable(self::T0));

        $this->assertNull($this->resultFor($edited, 1)->oldRating);
        $this->assertNull($this->resultFor($edited, 1)->newRating);

        // The later match is recomputed as if the fun match never existed.
        $this->assertSame(1200, $this->resultFor($later, 2)->oldRating);
        $this->assertSame(1225, $this->resultFor($later, 2)->newRating);
        $this->assertSame(1175, $this->resultFor($later, 3)->newRating);
    }

    /**
     * A rated two-team match that gets a third team is no longer rated: its
     * old ratings must go, or a later replay would start a team and its
     * players from them.
     */
    public function testAThirdTeamClearsTheRatingsOfTheMatch(): void
    {
        $edited = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1, 3 => 0], playersByTeamId: [1 => [10], 2 => [11]]);
        foreach ($edited->results as $result) {
            $result->oldRating = 1200;
            $result->newRating = 1225;
        }
        $this->participationFor($edited, 10)->oldRating = 1200;
        $this->participationFor($edited, 10)->newRating = 1225;
        $later = $this->buildMatch(2, '2026-03-02 12:00:00', [1 => 5, 3 => 0]);

        $this->buildService(window: [$edited, $later])->applyRatings($edited, new DateTimeImmutable(self::T0));

        foreach ([1, 2, 3] as $teamId) {
            $this->assertNull($this->resultFor($edited, $teamId)->oldRating, "team {$teamId}");
            $this->assertNull($this->resultFor($edited, $teamId)->newRating, "team {$teamId}");
        }
        $this->assertNull($this->participationFor($edited, 10)->oldRating);
        $this->assertNull($this->participationFor($edited, 10)->newRating);
        // The later match starts team 1 from the default, as if the edited match had no rating.
        $this->assertSame(1200, $this->resultFor($later, 1)->oldRating);
    }

    /**
     * Removing the first of three teams leaves the collection keyed 1 and 2;
     * the two teams left are rated all the same.
     */
    public function testAMatchWhoseFirstTeamWasRemovedIsRated(): void
    {
        $match = $this->buildMatch(1, self::T0, [1 => 0, 2 => 3, 3 => 1]);
        $match->removeResult($this->resultFor($match, 1));

        $this->buildService(window: [$match])->applyRatings($match, new DateTimeImmutable(self::T0));

        $this->assertSame(1225, $this->resultFor($match, 2)->newRating);
        $this->assertSame(1175, $this->resultFor($match, 3)->newRating);
    }

    public function testReplaySeedsFromLatestRatingBeforeTheWindow(): void
    {
        $match = $this->buildMatch(9, self::T0, [1 => 2, 2 => 1]);

        $service = $this->buildService(
            window: [$match],
            seed: static fn(int $teamId): ?int => $teamId === 1 ? 1300 : null,
        );
        $service->replayFrom(new DateTimeImmutable(self::T0));

        // prob(1300 vs 1200) = 0.6401, change = round(50 * 0.3599) = 18.
        $this->assertSame(1300, $this->resultFor($match, 1)->oldRating);
        $this->assertSame(1318, $this->resultFor($match, 1)->newRating);
        $this->assertSame(1200, $this->resultFor($match, 2)->oldRating);
        $this->assertSame(1182, $this->resultFor($match, 2)->newRating);
    }

    public function testSameTimestampMatchesAreRatedInRecordingOrder(): void
    {
        // The repository returns these unordered; recording order (id) breaks the tie.
        $recordedSecond = $this->buildMatch(8, self::T0, [2 => 1, 4 => 0]);
        $recordedFirst = $this->buildMatch(3, self::T0, [1 => 4, 2 => 2]);

        $this->buildService(window: [$recordedSecond, $recordedFirst])
            ->replayFrom(new DateTimeImmutable(self::T0));

        // Match 3 runs first: team 2 drops to 1175 and enters match 8 with it.
        $this->assertSame(1175, $this->resultFor($recordedFirst, 2)->newRating);
        $this->assertSame(1175, $this->resultFor($recordedSecond, 2)->oldRating);
    }

    public function testMatchWithoutTwoResultsIsSkipped(): void
    {
        $match = $this->buildMatch(null, self::T0, [1 => 5]);

        $this->buildService()->applyRatings($match);

        $this->assertNull($this->resultFor($match, 1)->oldRating);
        $this->assertNull($this->resultFor($match, 1)->newRating);
    }

    public function testEditMovedIntoThePastReplaysFromTheEarlierTimestamp(): void
    {
        $match = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1]);
        $previousTimestamp = new DateTimeImmutable('2026-02-20 12:00:00');

        $matchRepository = $this->createMock(MatchRepository::class);
        $matchRepository->expects($this->once())
            ->method('findPlayedFrom')
            ->with($previousTimestamp)
            ->willReturn([]);

        $service = new MatchRatingService(
            new EloCalculator(new EloParameters()),
            $matchRepository,
            $this->createStub(MatchResultRepository::class),
            $this->createStub(MatchParticipationRepository::class),
        );
        $service->applyRatings($match, $previousTimestamp);
    }

    public function testEditMovedIntoTheFutureReplaysFromTheOriginalTimestamp(): void
    {
        $match = $this->buildMatch(1, '2026-03-10 12:00:00', [1 => 3, 2 => 1]);
        $previousTimestamp = new DateTimeImmutable(self::T0);

        $matchRepository = $this->createMock(MatchRepository::class);
        $matchRepository->expects($this->once())
            ->method('findPlayedFrom')
            ->with($previousTimestamp)
            ->willReturn([]);

        $service = new MatchRatingService(
            new EloCalculator(new EloParameters()),
            $matchRepository,
            $this->createStub(MatchResultRepository::class),
            $this->createStub(MatchParticipationRepository::class),
        );
        $service->applyRatings($match, $previousTimestamp);
    }

    public function testOfficialMatchRatesParticipantsAgainstOpponentAverage(): void
    {
        $match = $this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10, 11], 2 => [12]]);

        $this->buildService()->applyRatings($match);

        // Everyone enters at the default 1200, so both side averages are 1200
        // and every player gets the team-sized change: +25 / -25.
        $this->assertSame(1200, $this->participationFor($match, 10)->oldRating);
        $this->assertSame(1225, $this->participationFor($match, 10)->newRating);
        $this->assertSame(1225, $this->participationFor($match, 11)->newRating);
        $this->assertSame(1200, $this->participationFor($match, 12)->oldRating);
        $this->assertSame(1175, $this->participationFor($match, 12)->newRating);
    }

    public function testPlayerRatingPitsIndividualAgainstOpponentAverage(): void
    {
        // Side B's average is (1300 + 1100) / 2 = 1200 — the same baseline as
        // the default-rated side A, but the two B players land differently.
        $match = $this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10], 2 => [11, 12]]);

        $this->buildService(
            playerSeed: static fn(int $userId): ?int => match ($userId) {
                11 => 1300,
                12 => 1100,
                default => null,
            },
        )->applyRatings($match);

        // Player 10: prob(1200 vs 1200) = 0.5, win -> +25.
        $this->assertSame(1225, $this->participationFor($match, 10)->newRating);
        // Player 11: prob(1300 vs 1200) = 0.6401, loss -> round(50 * -0.6401) = -32.
        $this->assertSame(1300, $this->participationFor($match, 11)->oldRating);
        $this->assertSame(1268, $this->participationFor($match, 11)->newRating);
        // Player 12: prob(1100 vs 1200) = 0.3599, loss -> round(50 * -0.3599) = -18.
        $this->assertSame(1100, $this->participationFor($match, 12)->oldRating);
        $this->assertSame(1082, $this->participationFor($match, 12)->newRating);
    }

    public function testFunMatchClearsStaleParticipantRatings(): void
    {
        $match = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1], MatchTypeEnum::FUN, [1 => [10], 2 => [11]]);
        $this->participationFor($match, 10)->oldRating = 1200;
        $this->participationFor($match, 10)->newRating = 1225;

        $this->buildService(window: [$match])->applyRatings($match, new DateTimeImmutable(self::T0));

        $this->assertNull($this->participationFor($match, 10)->oldRating);
        $this->assertNull($this->participationFor($match, 10)->newRating);
    }

    public function testMatchWithParticipantsOnOneSideOnlyIsSkippedForPlayers(): void
    {
        // Best effort: without an opponent baseline the match stays unrated for
        // players (stale ratings cleared), while the team rating still applies.
        $match = $this->buildMatch(null, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10]]);
        $this->participationFor($match, 10)->oldRating = 1200;
        $this->participationFor($match, 10)->newRating = 1225;

        $this->buildService()->applyRatings($match);

        $this->assertNull($this->participationFor($match, 10)->oldRating);
        $this->assertNull($this->participationFor($match, 10)->newRating);
        $this->assertSame(1225, $this->resultFor($match, 1)->newRating);
    }

    public function testPlayerChainPropagatesAcrossMatches(): void
    {
        // Player 10 carries their rating into the next match; player 12 starts
        // at the default. Team propagation is pinned in the tests above — this
        // is the player-level equivalent.
        $first = $this->buildMatch(1, self::T0, [1 => 3, 2 => 1], playersByTeamId: [1 => [10], 2 => [11]]);
        $later = $this->buildMatch(2, '2026-03-02 12:00:00', [3 => 5, 4 => 0], playersByTeamId: [3 => [10], 4 => [12]]);

        $this->buildService(window: [$first, $later])->applyRatings($first, new DateTimeImmutable(self::T0));

        $this->assertSame(1225, $this->participationFor($first, 10)->newRating);
        // prob(1225 vs 1200) = 0.5359, win -> round(50 * 0.4641) = 23.
        $this->assertSame(1225, $this->participationFor($later, 10)->oldRating);
        $this->assertSame(1248, $this->participationFor($later, 10)->newRating);
        $this->assertSame(1200, $this->participationFor($later, 12)->oldRating);
        $this->assertSame(1177, $this->participationFor($later, 12)->newRating);
    }

    public function testReplaySeedsPlayerRatingsFromBeforeTheWindow(): void
    {
        $match = $this->buildMatch(9, self::T0, [1 => 2, 2 => 1], playersByTeamId: [1 => [10], 2 => [11]]);

        $service = $this->buildService(
            window: [$match],
            playerSeed: static fn(int $userId): ?int => $userId === 10 ? 1300 : null,
        );
        $service->replayFrom(new DateTimeImmutable(self::T0));

        // Player 10 (seeded 1300) vs opponent average 1200: prob 0.6401,
        // change = round(50 * 0.3599) = 18.
        $this->assertSame(1300, $this->participationFor($match, 10)->oldRating);
        $this->assertSame(1318, $this->participationFor($match, 10)->newRating);
        $this->assertSame(1200, $this->participationFor($match, 11)->oldRating);
        $this->assertSame(1182, $this->participationFor($match, 11)->newRating);
    }

    /**
     * @param list<MatchEntity> $window matches the repository returns at or after the replay start
     * @param (callable(int): ?int)|null $seed team ratings before the window, per team id
     * @param (callable(int): ?int)|null $playerSeed player ratings before the window, per user id
     */
    private function buildService(array $window = [], ?callable $seed = null, ?callable $playerSeed = null): MatchRatingService
    {
        $matchRepository = $this->createStub(MatchRepository::class);
        $matchRepository->method('findPlayedFrom')->willReturn($window);

        $resultRepository = $this->createStub(MatchResultRepository::class);
        $resultRepository->method('findLatestRatingForTeam')
            ->willReturnCallback($seed ?? static fn(): ?int => null);

        $participationRepository = $this->createStub(MatchParticipationRepository::class);
        $participationRepository->method('findLatestRatingForUser')
            ->willReturnCallback($playerSeed ?? static fn(): ?int => null);

        return new MatchRatingService(
            new EloCalculator(new EloParameters()),
            $matchRepository,
            $resultRepository,
            $participationRepository,
        );
    }

    /**
     * @param array<int, int> $scoresByTeamId team id => scored points, in recorded order
     * @param array<int, list<int>> $playersByTeamId team id => participating user ids
     */
    private function buildMatch(
        ?int $id,
        string $playedAt,
        array $scoresByTeamId,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
        array $playersByTeamId = [],
    ): MatchEntity {
        $match = new MatchEntity(new UserEntity());
        $match->id = $id;
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->duration = new DateInterval('PT30M');
        $match->type = $type;

        foreach ($scoresByTeamId as $teamId => $score) {
            $team = new TeamEntity(new UserEntity());
            $team->id = $teamId;
            $team->name = 'Team ' . $teamId;

            $result = new MatchResultEntity();
            $result->team = $team;
            $result->score = $score;
            $match->addResult($result);

            foreach ($playersByTeamId[$teamId] ?? [] as $userId) {
                $user = new UserEntity();
                $user->id = $userId;
                $user->username = 'player' . $userId;
                $result->addParticipant($user);
            }
        }

        return $match;
    }

    /** The side of this team becomes a side without a league team, only "red". */
    private function withoutTeam(MatchEntity $match, int $teamId): MatchEntity
    {
        $result = $this->resultFor($match, $teamId);
        $result->team = null;
        $result->teamColor = 'red';

        return $match;
    }

    private function participationFor(MatchEntity $match, int $userId): MatchParticipationEntity
    {
        foreach ($match->results as $result) {
            foreach ($result->participations as $participation) {
                if ($participation->user->id === $userId) {
                    return $participation;
                }
            }
        }

        $this->fail(sprintf('Match has no participation for user %d.', $userId));
    }

    private function resultFor(MatchEntity $match, int $teamId): MatchResultEntity
    {
        foreach ($match->results as $result) {
            if ($result->team?->id === $teamId) {
                return $result;
            }
        }

        $this->fail(sprintf('Match has no result for team %d.', $teamId));
    }
}
