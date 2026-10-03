<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchParticipationRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the player rating lookup that service tests stub away:
 * "latest rating per user" seeds the replay window and (later) feeds the
 * profile display. Mirrors MatchResultRepositoryTest. Each test runs in a
 * transaction that is rolled back on teardown.
 */
class MatchParticipationRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MatchParticipationRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->repository = $this->entityManager->getRepository(MatchParticipationEntity::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testFindLatestRatingForUserReturnsMostRecentRatedParticipation(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2026-01-10 12:00:00', 1150);
        $this->recordParticipation($user, '2026-02-10 12:00:00', 1175);

        $this->assertSame(1175, $this->repository->findLatestRatingForUser($user->id));
    }

    public function testFindLatestRatingForUserRespectsTimestampBoundary(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2026-01-10 12:00:00', 1150);
        $this->recordParticipation($user, '2026-02-10 12:00:00', 1175);

        $this->assertSame(
            1150,
            $this->repository->findLatestRatingForUser($user->id, new DateTimeImmutable('2026-01-15 00:00:00')),
        );
    }

    public function testFindLatestRatingForUserBoundaryIsAnInstant(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2026-01-10T12:00:00Z', 1150);
        $this->recordParticipation($user, '2026-01-10T13:00:00Z', 1175);

        // 13:30 at +01:00 is 12:30 UTC: only the first match lies before it.
        $this->assertSame(
            1150,
            $this->repository->findLatestRatingForUser($user->id, new DateTimeImmutable('2026-01-10T13:30:00+01:00')),
        );
    }

    public function testFindLatestRatingForUserReturnsNullWithoutParticipations(): void
    {
        $user = $this->createUser();

        $this->assertNull($this->repository->findLatestRatingForUser($user->id));
    }

    public function testFindLatestRatingForUserIgnoresFunMatches(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2026-01-10 12:00:00', 1150);
        // The fun match is the most recent one but carries no rating (null);
        // the rating must come from the last official match instead.
        $this->recordParticipation($user, '2026-02-10 12:00:00', null, MatchTypeEnum::FUN);

        $this->assertSame(1150, $this->repository->findLatestRatingForUser($user->id));
    }

    public function testFindLatestRatingForUserSkipsUnratedRowsInOfficialMatches(): void
    {
        // An official match without a recorded opponent baseline leaves null
        // ratings on its participation rows; the lookup must look past them.
        $user = $this->createUser();
        $this->recordParticipation($user, '2026-01-10 12:00:00', 1150);
        $this->recordParticipation($user, '2026-02-10 12:00:00', null);

        $this->assertSame(1150, $this->repository->findLatestRatingForUser($user->id));
    }

    private function createUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function recordParticipation(
        UserEntity $user,
        string $playedAt,
        ?int $newRating,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
    ): void {
        $team = new TeamEntity(null);
        $team->name = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);

        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->type = $type;

        $result = new MatchResultEntity();
        $result->team = $team;
        $match->addResult($result);

        $participation = new MatchParticipationEntity();
        $participation->user = $user;
        $participation->newRating = $newRating;
        $result->addParticipation($participation);

        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }
}
