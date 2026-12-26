<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Each test runs in a transaction that is rolled back on teardown. */
final class TeamRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private TeamRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(TeamEntity::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testCountMembersPerTeamCountsEachTeamsOwnMembers(): void
    {
        $three = $this->team(3);
        $one = $this->team(1);
        $empty = $this->team(0);

        $counts = $this->repository->countMembersPerTeam();

        self::assertSame(3, $counts[$three->id]);
        self::assertSame(1, $counts[$one->id]);
        self::assertArrayNotHasKey($empty->id, $counts);
    }

    private function team(int $members): TeamEntity
    {
        $team = new TeamEntity(null);
        $team->name = 'repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        for ($i = 0; $i < $members; $i++) {
            $user = new UserEntity();
            $user->username = 'repo-test-' . bin2hex(random_bytes(6));
            $user->team = $team;
            $this->entityManager->persist($user);
        }
        $this->entityManager->flush();

        return $team;
    }
}
