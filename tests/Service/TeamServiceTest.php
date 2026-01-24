<?php

namespace App\Tests\Service;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Service\TeamService;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;

class TeamServiceTest extends TestCase
{
    public function testDeactivateTeamDissociatesMembersAndMarksDeactivated(): void
    {
        // 1. Mock dependencies
        $repository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);

        // 2. Setup Data
        $team = new TeamEntity();
        $member = new UserEntity();
        $owner = new UserEntity();

        // Simulate relationship
        $member->team = $team;
        $team->members = new ArrayCollection([$member]);
        $team->owner = $owner;

        // 3. Expectation: remove must NOT be called
        $entityManager->expects($this->never())
            ->method('remove');
        $entityManager->expects($this->once())
            ->method('flush');

        // 4. Execute
        $service = new TeamService($entityManager, $logger, $matchResultRepository, $repository, $security);
        $service->deactivateTeam($owner, $team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
        $this->assertTrue($team->isDeactivated, 'Team should be marked as deactivated');
        $this->assertNull($team->owner, 'Team should not retain an owner after deactivation');
    }

    public function testDeleteTeamDeletesWhenNoMatchesExist(): void
    {
        // 1. Mock dependencies
        $repository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createMock(MatchResultRepository::class);

        // 2. Setup Data
        $team = new TeamEntity();
        $team->id = 1;
        $member = new UserEntity();
        $owner = new UserEntity();

        // Simulate relationship
        $member->team = $team;
        $team->members = new ArrayCollection([$member]);
        $team->owner = $owner;

        $matchResultRepository->expects($this->once())
            ->method('hasTeamMatches')
            ->with($team->id)
            ->willReturn(false);

        // 3. Expectation: remove and flush must be called
        $entityManager->expects($this->once())
            ->method('remove')
            ->with($team);
        $entityManager->expects($this->once())
            ->method('flush');

        // 4. Execute
        $service = new TeamService($entityManager, $logger, $matchResultRepository, $repository, $security);
        $service->deleteTeam($owner, $team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
        $this->assertFalse($team->isDeactivated, 'Team should not be marked as deactivated for hard deletion');
        $this->assertNull($team->owner, 'Team should not retain an owner after deletion');
    }

    public function testDeleteTeamThrowsWhenMatchesExist(): void
    {
        // 1. Mock dependencies
        $repository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createMock(MatchResultRepository::class);

        // 2. Setup Data
        $team = new TeamEntity();
        $team->id = 1;
        $owner = new UserEntity();

        $matchResultRepository->expects($this->once())
            ->method('hasTeamMatches')
            ->with($team->id)
            ->willReturn(true);

        $entityManager->expects($this->never())
            ->method('remove');

        // 3. Execute
        $service = new TeamService($entityManager, $logger, $matchResultRepository, $repository, $security);

        $this->expectException(\LogicException::class);
        $service->deleteTeam($owner, $team);
    }
}
