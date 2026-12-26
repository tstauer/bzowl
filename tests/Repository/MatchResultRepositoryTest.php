<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchResultRepository;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the rating lookups that service tests stub away:
 * "latest rating per team" feeds the score column on the team pages.
 * Each test runs in a transaction that is rolled back on teardown.
 */
class MatchResultRepositoryTest extends KernelTestCase
{
    use DefaultTimezoneTrait;

    private EntityManagerInterface $entityManager;
    private MatchResultRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(MatchResultEntity::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testFindLatestRatingForTeamReturnsMostRecentMatchRating(): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2026-01-10 12:00:00', 1150);
        $this->recordResult($team, '2026-02-10 12:00:00', 1175);

        $this->assertSame(1175, $this->repository->findLatestRatingForTeam($team->id));
    }

    public function testFindLatestRatingForTeamRespectsTimestampBoundary(): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2026-01-10 12:00:00', 1150);
        $this->recordResult($team, '2026-02-10 12:00:00', 1175);

        $this->assertSame(
            1150,
            $this->repository->findLatestRatingForTeam($team->id, new DateTimeImmutable('2026-01-15 00:00:00')),
        );
    }

    public function testFindLatestRatingForTeamBoundaryIsAnInstant(): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2026-01-10T12:00:00Z', 1150);
        $this->recordResult($team, '2026-01-10T13:00:00Z', 1175);

        // 13:30 at +01:00 is 12:30 UTC: only the first match lies before it.
        $this->assertSame(
            1150,
            $this->repository->findLatestRatingForTeam($team->id, new DateTimeImmutable('2026-01-10T13:30:00+01:00')),
        );
    }

    public function testGetRecentMatchesWindowDoesNotDependOnDefaultTimezone(): void
    {
        $team = $this->createTeam();
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->recordResult($team, $now->modify('-12 hours')->format('c'), 1150);
        $this->recordResult($team, $now->modify('-36 hours')->format('c'), 1175);

        // A server running in UTC+14 must still see exactly the last 24 hours.
        $this->useDefaultTimezone(self::FAR_FROM_UTC);
        $results = $this->repository->getRecentMatches($team->id, new DateInterval('PT24H'));

        $this->assertSame([1150], array_map(static fn(MatchResultEntity $r): ?int => $r->newRating, $results));
    }

    /** The team list's activity: any match type counts, once per match, up to exactly the given moment. */
    public function testFindDurationsPerTeamSinceListsEachRecentMatchOfEachTeam(): void
    {
        $alpha = $this->createTeam();
        $bravo = $this->createTeam();
        $idle = $this->createTeam();
        $this->recordResult($alpha, '2999-01-10T12:00:00Z', 1150);
        $this->recordMatch('2999-01-11T12:00:00Z', [[$alpha, 3], [$bravo, 1]], MatchTypeEnum::FUN);
        // 13:00 at +01:00 is 12:00 UTC, the moment itself: no longer recent.
        $this->recordResult($idle, '2999-01-09T12:00:00Z', 1150);

        $durations = $this->repository->findDurationsPerTeamSince(new DateTimeImmutable('2999-01-09T13:00:00+01:00'));

        $this->assertCount(2, $durations[$alpha->id]);
        $this->assertCount(1, $durations[$bravo->id]);
        $this->assertContainsOnlyInstancesOf(DateInterval::class, $durations[$alpha->id]);
        $this->assertArrayNotHasKey($idle->id, $durations);
    }

    public function testAMatchAgainstAColourCountsForTheActivityOfTheTeamOnly(): void
    {
        $alpha = $this->createTeam();
        $this->recordMatch('2999-01-11T12:00:00Z', [[$alpha, 3], [null, 1]]);

        $durations = $this->repository->findDurationsPerTeamSince(new DateTimeImmutable('2999-01-01T00:00:00Z'));

        $this->assertSame([$alpha->id], array_keys($durations));
        $this->assertCount(1, $durations[$alpha->id]);
    }

    public function testFindLatestRatingForTeamReturnsNullWithoutMatches(): void
    {
        $team = $this->createTeam();

        $this->assertNull($this->repository->findLatestRatingForTeam($team->id));
    }

    public function testFindLatestRatingForTeamIgnoresFunMatches(): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2026-01-10 12:00:00', 1150);
        // The fun match is the most recent one but carries no rating (null);
        // the team's rating must come from the last official match instead.
        $this->recordResult($team, '2026-02-10 12:00:00', null, MatchTypeEnum::FUN);

        $this->assertSame(1150, $this->repository->findLatestRatingForTeam($team->id));
    }

    public function testFindLatestRatingForTeamIgnoresOfficialMatchesThatWereNotRated(): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2026-01-10 12:00:00', 1150);
        // An official match of three teams is stored without ratings. It is the
        // most recent one, but the team still stands where its last rated match left it.
        $this->recordResult($team, '2026-02-10 12:00:00', null);

        $this->assertSame(1150, $this->repository->findLatestRatingForTeam($team->id));
    }

    public function testFindLatestRatingsPerTeamIgnoresOfficialMatchesThatWereNotRated(): void
    {
        $team = $this->createTeam();
        $neverRated = $this->createTeam();
        $this->recordResult($team, '2026-01-10 12:00:00', 1150);
        $this->recordResult($team, '2026-02-10 12:00:00', null);
        $this->recordResult($neverRated, '2026-02-10 12:00:00', null);

        $ratings = $this->repository->findLatestRatingsPerTeam();

        $this->assertSame(1150, $ratings[$team->id]);
        // No rating is not a rating of 0: the caller falls back to the default.
        $this->assertArrayNotHasKey($neverRated->id, $ratings);
    }

    public function testFindLatestRatingsPerTeamMapsLatestMatchPerTeam(): void
    {
        $teamA = $this->createTeam();
        $teamB = $this->createTeam();
        $teamWithoutMatches = $this->createTeam();

        $this->recordResult($teamA, '2026-01-10 12:00:00', 1150);
        $this->recordResult($teamA, '2026-02-10 12:00:00', 1175);
        $this->recordResult($teamB, '2026-01-20 12:00:00', 1300);

        // Fixture teams may add more entries; only the teams created here are asserted.
        $ratings = $this->repository->findLatestRatingsPerTeam();

        $this->assertSame(1175, $ratings[$teamA->id]);
        $this->assertSame(1300, $ratings[$teamB->id]);
        $this->assertArrayNotHasKey($teamWithoutMatches->id, $ratings);
    }

    public function testFindLatestRatingsPerTeamIgnoresFunMatches(): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2026-01-10 12:00:00', 1150);
        // A fun match later than the official one must not shadow the rating —
        // this pins the type filter in the correlated MAX(timestamp) subquery too.
        $this->recordResult($team, '2026-02-10 12:00:00', null, MatchTypeEnum::FUN);

        $ratings = $this->repository->findLatestRatingsPerTeam();

        $this->assertSame(1150, $ratings[$team->id]);
    }

    public function testFindOfficialScoresBetweenGroupsTheScoresOfEachMatch(): void
    {
        $alpha = $this->createTeam();
        $bravo = $this->createTeam();
        $match = $this->recordMatch('2999-04-10T12:00:00Z', [[$alpha, 3], [$bravo, 1]]);

        $scores = $this->repository->findOfficialScoresBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        );

        $this->assertSame([$match->id => [$alpha->id => 3, $bravo->id => 1]], $scores);
    }

    public function testFindOfficialScoresBetweenIncludesTheStartAndExcludesTheEnd(): void
    {
        $alpha = $this->createTeam();
        $bravo = $this->createTeam();
        $atStart = $this->recordMatch('2999-04-01T00:00:00Z', [[$alpha, 1], [$bravo, 0]]);
        $lastSecond = $this->recordMatch('2999-06-30T23:59:59Z', [[$alpha, 2], [$bravo, 0]]);
        $this->recordMatch('2999-07-01T00:00:00Z', [[$alpha, 3], [$bravo, 0]]);

        $scores = $this->repository->findOfficialScoresBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        );

        $this->assertSame([$atStart->id, $lastSecond->id], array_keys($scores));
    }

    public function testFindOfficialScoresBetweenSkipsFunMatches(): void
    {
        $alpha = $this->createTeam();
        $bravo = $this->createTeam();
        $this->recordMatch('2999-04-10T12:00:00Z', [[$alpha, 3], [$bravo, 1]], MatchTypeEnum::FUN);

        $this->assertSame([], $this->repository->findOfficialScoresBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        ));
    }

    /**
     * The standings rank league teams against each other, so the whole match is
     * left out, not only the side without a team (docs/intent/match-api.md).
     */
    public function testFindOfficialScoresBetweenLeavesOutAMatchWithASideWithoutATeam(): void
    {
        $alpha = $this->createTeam();
        $bravo = $this->createTeam();
        $this->recordMatch('2999-04-10T12:00:00Z', [[$alpha, 3], [null, 1]]);
        $this->recordMatch('2999-04-11T12:00:00Z', [[$alpha, 3], [$bravo, 2], [null, 1]]);
        $counted = $this->recordMatch('2999-04-12T12:00:00Z', [[$alpha, 2], [$bravo, 0]]);

        $scores = $this->repository->findOfficialScoresBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        );

        $this->assertSame([$counted->id => [$alpha->id => 2, $bravo->id => 0]], $scores);
    }

    /**
     * Past season standings show the rating a team had when the season ended,
     * not the one it has today.
     */
    public function testFindLatestRatingsPerTeamCanStopBeforeAMoment(): void
    {
        $team = $this->createTeam();
        $laterTeam = $this->createTeam();
        $this->recordResult($team, '2999-01-10T12:00:00Z', 1150);
        $this->recordResult($team, '2999-02-10T12:00:00Z', 1175);
        $this->recordResult($laterTeam, '2999-02-10T12:00:00Z', 1300);

        $ratings = $this->repository->findLatestRatingsPerTeam(new DateTimeImmutable('2999-02-01T00:00:00Z'));

        $this->assertSame(1150, $ratings[$team->id]);
        $this->assertArrayNotHasKey($laterTeam->id, $ratings);
    }

    /** Two matches at the same time: the one recorded later counts, today and in a past season. */
    #[TestWith([null])]
    #[TestWith(['2999-02-01T00:00:00Z'])]
    public function testFindLatestRatingsPerTeamTakesTheLaterRecordedOfTwoMatchesAtTheSameTime(?string $before): void
    {
        $team = $this->createTeam();
        $this->recordResult($team, '2999-01-10T12:00:00Z', 1190);
        $this->recordResult($team, '2999-01-10T12:00:00Z', 1175);
        // Recorded last, but played first.
        $this->recordResult($team, '2999-01-09T12:00:00Z', 1150);

        $ratings = $this->repository->findLatestRatingsPerTeam($before === null ? null : new DateTimeImmutable($before));

        $this->assertSame(1175, $ratings[$team->id]);
    }

    /**
     * A subquery that runs again for every result makes the team pages slower
     * with the square of the number of matches: 4000 matches took 1.5 seconds.
     */
    #[TestWith([null])]
    #[TestWith(['2999-02-01T00:00:00Z'])]
    public function testFindLatestRatingsPerTeamDoesNotSearchAgainForEveryResult(?string $before): void
    {
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        $queries->reset();
        $this->repository->findLatestRatingsPerTeam($before === null ? null : new DateTimeImmutable($before));
        $executed = $queries->getData()['default'];

        $this->assertCount(1, $executed);
        $plan = $this->entityManager->getConnection()
            ->executeQuery('EXPLAIN QUERY PLAN ' . $executed[0]['sql'], array_values($executed[0]['params']), array_values($executed[0]['types']))
            ->fetchAllAssociative();
        $this->assertStringNotContainsString('CORRELATED', implode("\n", array_column($plan, 'detail')));
    }

    public function testFindTeamHistoryIsInPlayedOrderWithEveryResultOfEachMatch(): void
    {
        $team = $this->createTeam();
        $kub = $this->createTeam();
        $leffler = $this->createTeam();
        $other = $this->createTeam();
        $later = $this->recordMatch('2026-03-10 12:00:00', [[$leffler, 1], [$team, 6], [$kub, 4]]);
        $earlier = $this->recordMatch('2026-02-10 12:00:00', [[$team, 5], [$kub, 3]]);
        $this->recordMatch('2026-02-20 12:00:00', [[$kub, 2], [$other, 1]]);
        $this->entityManager->clear();

        $history = $this->repository->findTeamHistory($team->id);

        $this->assertSame([$earlier->id, $later->id], array_map(static fn (MatchResultEntity $r): ?int => $r->match->id, $history));
        $this->assertSame($team->id, $history[0]->team->id);
        $this->assertCount(2, $history[0]->match->results);
        $this->assertSame([1, 6, 4], array_map(
            static fn (MatchResultEntity $r): int => $r->score,
            array_values($history[1]->match->results->toArray()),
        ));
        // Loaded in the same query: no lazy collection or team proxy left to
        // fetch one by one (n+1) when the opponents are read.
        foreach ($history as $result) {
            $this->assertInstanceOf(PersistentCollection::class, $result->match->results);
            $this->assertTrue($result->match->results->isInitialized());
            foreach ($result->match->results as $matchResult) {
                $this->assertFalse($this->entityManager->isUninitializedObject($matchResult->team));
            }
        }
    }

    public function testFindTeamHistoryKeepsAnOpponentWithoutATeam(): void
    {
        $team = $this->createTeam();
        $this->recordMatch('2026-03-10 12:00:00', [[$team, 6], [null, 4]]);
        $this->entityManager->clear();

        $history = $this->repository->findTeamHistory($team->id);

        $this->assertCount(1, $history);
        $this->assertSame([6, 4], array_map(
            static fn (MatchResultEntity $r): int => $r->score,
            array_values($history[0]->match->results->toArray()),
        ));
    }

    private function createTeam(): TeamEntity
    {
        $team = new TeamEntity(null);
        $team->name = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function recordResult(
        TeamEntity $team,
        string $playedAt,
        ?int $newRating,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
    ): void {
        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->type = $type;

        $result = new MatchResultEntity();
        $result->team = $team;
        $result->newRating = $newRating;
        $match->addResult($result);

        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }

    /**
     * @param list<array{TeamEntity|null, int}> $scores one team and its score per result; null: a side without a team, only "red"
     */
    private function recordMatch(string $playedAt, array $scores, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL): MatchEntity
    {
        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->type = $type;

        foreach ($scores as [$team, $score]) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->teamColor = $team === null ? 'red' : null;
            $result->score = $score;
            $match->addResult($result);
        }

        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }
}
