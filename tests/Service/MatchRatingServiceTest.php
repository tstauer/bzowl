<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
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
        // prob(1175 vs 1200) = 0.4641, change = trunc(50 * 0.5359) = 26.
        $this->assertSame(1175, $this->resultFor($later, 2)->oldRating);
        $this->assertSame(1201, $this->resultFor($later, 2)->newRating);
        $this->assertSame(1200, $this->resultFor($later, 3)->oldRating);
        $this->assertSame(1174, $this->resultFor($later, 3)->newRating);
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

    public function testReplaySeedsFromLatestRatingBeforeTheWindow(): void
    {
        $match = $this->buildMatch(9, self::T0, [1 => 2, 2 => 1]);

        $service = $this->buildService(
            window: [$match],
            seed: static fn(int $teamId): ?int => $teamId === 1 ? 1300 : null,
        );
        $service->replayFrom(new DateTimeImmutable(self::T0));

        // prob(1300 vs 1200) = 0.6401, change = trunc(50 * 0.3599) = 17.
        $this->assertSame(1300, $this->resultFor($match, 1)->oldRating);
        $this->assertSame(1317, $this->resultFor($match, 1)->newRating);
        $this->assertSame(1200, $this->resultFor($match, 2)->oldRating);
        $this->assertSame(1183, $this->resultFor($match, 2)->newRating);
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
        );
        $service->applyRatings($match, $previousTimestamp);
    }

    /**
     * @param list<MatchEntity> $window matches the repository returns at or after the replay start
     * @param (callable(int): ?int)|null $seed ratings before the window, per team id
     */
    private function buildService(array $window = [], ?callable $seed = null): MatchRatingService
    {
        $matchRepository = $this->createStub(MatchRepository::class);
        $matchRepository->method('findPlayedFrom')->willReturn($window);

        $resultRepository = $this->createStub(MatchResultRepository::class);
        $resultRepository->method('findLatestRatingForTeam')
            ->willReturnCallback($seed ?? static fn(): ?int => null);

        return new MatchRatingService(
            new EloCalculator(new EloParameters()),
            $matchRepository,
            $resultRepository,
        );
    }

    /**
     * @param array<int, int> $scoresByTeamId team id => scored points, in recorded order
     */
    private function buildMatch(
        ?int $id,
        string $playedAt,
        array $scoresByTeamId,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
    ): MatchEntity {
        $match = new MatchEntity();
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
        }

        return $match;
    }

    private function resultFor(MatchEntity $match, int $teamId): MatchResultEntity
    {
        foreach ($match->results as $result) {
            if ($result->team->id === $teamId) {
                return $result;
            }
        }

        $this->fail(sprintf('Match has no result for team %d.', $teamId));
    }
}
