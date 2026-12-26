<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\UserStatusEnum;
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
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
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

    /** The player list's Rating column: one query for a page, the same rule as findLatestRatingForUser(). */
    public function testFindLatestRatingsForUsersGivesEachTheirOwnLatest(): void
    {
        $first = $this->createUser();
        $this->recordParticipation($first, '2026-01-10 12:00:00', 1150);
        $this->recordParticipation($first, '2026-02-10 12:00:00', 1175);
        $this->recordParticipation($first, '2026-03-10 12:00:00', null, MatchTypeEnum::FUN);
        $this->recordParticipation($first, '2026-03-11 12:00:00', null);
        $second = $this->createUser();
        $this->recordParticipation($second, '2026-01-12 12:00:00', 1230);
        $never = $this->createUser();

        $ratings = $this->repository->findLatestRatingsForUsers([$first->id, $second->id, $never->id]);

        $this->assertSame([$first->id => 1175, $second->id => 1230], $ratings);
        $this->assertSame([], $this->repository->findLatestRatingsForUsers([]));
    }

    public function testFindActivityRowsBetweenListsEachRecordedParticipationInTheWindow(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2999-04-10T12:00:00Z', null, duration: 'PT30M');
        $this->recordParticipation($user, '2999-05-10T12:00:00Z', null, MatchTypeEnum::FUN, 'PT15M');
        $this->recordParticipation($user, '2999-07-01T00:00:00Z', null);

        $rows = $this->rowsOf($user, $this->repository->findActivityRowsBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        ));

        $this->assertCount(2, $rows);
        $this->assertSame($user->username, $rows[0]['username']);
        $this->assertSame(MatchTypeEnum::OFFICIAL, $rows[0]['type']);
        $this->assertSame(30, $rows[0]['duration']->i);
        $this->assertSame(MatchTypeEnum::FUN, $rows[1]['type']);
        $this->assertSame(15, $rows[1]['duration']->i);
    }

    public function testFindActivityRowsWithoutBoundsCoversTheWholeHistory(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2001-04-10T12:00:00Z', null);
        $this->recordParticipation($user, '2999-04-10T12:00:00Z', null);

        $this->assertCount(2, $this->rowsOf($user, $this->repository->findActivityRowsBetween()));
    }

    public function testFindActivityRowsCanBeLimitedToSomePlayers(): void
    {
        $listed = $this->createUser();
        $other = $this->createUser();
        $this->recordParticipation($listed, '2999-04-10T12:00:00Z', null);
        $this->recordParticipation($other, '2999-04-10T12:00:00Z', null);

        $rows = $this->repository->findActivityRowsBetween(userIds: [$listed->id]);

        $this->assertSame([$listed->id], array_values(array_unique(array_column($rows, 'userId'))));
    }

    public function testCountParticipationsCountsEveryRecordedMatchOfAPlayer(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2001-04-10T12:00:00Z', null);
        $this->recordParticipation($user, '2999-04-10T12:00:00Z', null, MatchTypeEnum::FUN);

        $this->assertSame(2, $this->repository->countParticipations($user->id));
        $this->assertSame(0, $this->repository->countParticipations($this->createUser()->id));
    }

    /**
     * Deleted accounts are gone from the league; their old matches no longer
     * put their name on a leaderboard.
     */
    public function testFindActivityRowsSkipsDeletedPlayers(): void
    {
        $user = $this->createUser();
        $user->status = UserStatusEnum::DELETED;
        $this->recordParticipation($user, '2999-04-10T12:00:00Z', null);

        $this->assertSame([], $this->rowsOf($user, $this->repository->findActivityRowsBetween()));
    }

    public function testFindPlayerHistoryKeepsSidesWithoutATeam(): void
    {
        $user = $this->createUser();
        $this->recordParticipation($user, '2026-03-01 12:00:00', null);
        $match = $this->entityManager->getRepository(MatchParticipationEntity::class)->findOneBy(['user' => $user])->matchResult->match;
        $match->results->first()->team = null;
        $match->results->first()->teamColor = 'red';
        $other = new MatchResultEntity();
        $other->teamColor = 'blue';
        $match->addResult($other);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $history = $this->repository->findPlayerHistory($user->id);

        $this->assertCount(1, $history);
        $this->assertCount(2, $history[0]->matchResult->match->results);
    }

    /**
     * @param list<array{userId: int, username: string, type: MatchTypeEnum, duration: \DateInterval}> $rows
     * @return list<array{userId: int, username: string, type: MatchTypeEnum, duration: \DateInterval}> only the rows of one user
     */
    private function rowsOf(UserEntity $user, array $rows): array
    {
        return array_values(array_filter($rows, static fn(array $row): bool => $row['userId'] === $user->id));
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
        string $duration = 'PT30M',
    ): void {
        $team = new TeamEntity(null);
        $team->name = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);

        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->type = $type;
        $match->duration = new \DateInterval($duration);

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
