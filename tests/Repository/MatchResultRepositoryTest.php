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
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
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
}
