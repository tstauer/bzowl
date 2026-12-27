<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Service\MatchRatingService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * A referee enters two matches, an admin corrects the first one later. Stored
 * and loaded again, both matches still say who entered them and when. Only the
 * corrected match is "last modified"; the later one just got new ratings from
 * the replay. Each test runs in a transaction that is rolled back on teardown.
 */
final class MatchEntityListenerDatabaseTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testOnlyTheCorrectedMatchCountsAsModified(): void
    {
        $referee = $this->logIn('referee1');
        [$teamA, $teamB] = [$this->createTeam(), $this->createTeam()];
        $earlier = $this->enterMatch($referee, $teamA, $teamB, '2030-03-01 12:00:00', [3, 1]);
        $later = $this->enterMatch($referee, $teamA, $teamB, '2030-03-02 12:00:00', [2, 2]);
        $enteredAt = $earlier->createdAt;
        [$earlierId, $laterId] = [$earlier->id, $later->id];
        $laterRatingBefore = $later->results->first()->newRating;
        $this->entityManager->clear();

        $earlier = $this->entityManager->find(MatchEntity::class, $earlierId);
        $this->assertNull($earlier->getLastModifiedBy(), 'Entering a match is not a modification');

        $admin = $this->logIn('admin1');
        // Team A lost after all (3:1 becomes 0:1): only the outcome moves the rating.
        $earlier->results->first()->score = 0;
        self::getContainer()->get(MatchRatingService::class)->applyRatings($earlier, $earlier->timestamp);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $earlier = $this->entityManager->find(MatchEntity::class, $earlierId);
        $this->assertSame($referee->id, $earlier->createdBy->id);
        // The column stores whole seconds.
        $this->assertSame($enteredAt->format('Y-m-d H:i:s'), $earlier->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame($admin->id, $earlier->getLastModifiedBy()?->id);

        $later = $this->entityManager->find(MatchEntity::class, $laterId);
        $this->assertNotSame($laterRatingBefore, $later->results->first()->newRating, 'The replay must reach the later match');
        $this->assertNull($later->getLastModifiedBy());
        $this->assertNull($later->getLastModifiedAt());
    }

    public function testWhoeverCorrectsTheMapEditedTheMatch(): void
    {
        $match = $this->enterMatch($this->logIn('referee1'), $this->createTeam(), $this->createTeam(), '2030-03-01 12:00:00', [3, 1]);
        $admin = $this->logIn('admin1');

        $match->map = 'hix';
        $this->entityManager->flush();
        $this->entityManager->clear();

        $match = $this->entityManager->find(MatchEntity::class, $match->id);
        $this->assertSame(['hix', $admin->id], [$match->map, $match->getLastModifiedBy()?->id]);
    }

    /**
     * @param array{int, int} $scores
     */
    private function enterMatch(UserEntity $enterer, TeamEntity $teamA, TeamEntity $teamB, string $playedAt, array $scores): MatchEntity
    {
        $match = new MatchEntity($enterer);
        $match->timestamp = new DateTimeImmutable($playedAt);
        foreach ([$teamA, $teamB] as $index => $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->score = $scores[$index];
            $match->addResult($result);
        }

        self::getContainer()->get(MatchRatingService::class)->applyRatings($match);
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function createTeam(): TeamEntity
    {
        $team = new TeamEntity(null);
        $team->name = 'listener-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        // The rating lookups need the team's id.
        $this->entityManager->flush();

        return $team;
    }

    private function logIn(string $username): UserEntity
    {
        $user = $this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => $username]);
        $this->assertNotNull($user, $username . ' is missing from the test fixtures');

        self::getContainer()->get(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        return $user;
    }
}
