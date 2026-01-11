<?php

namespace App\Tests\Service;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Service\TeamService;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

class TeamServiceTest extends TestCase
{
    public function testDeleteTeamDissociatesMembersAndRemovesTeam(): void
    {
        // 1. Mock dependencies
        $repository = $this->createMock(TeamRepository::class);
        $security = $this->createMock(Security::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        // 2. Setup Data
        $team = new TeamEntity();
        $member = new UserEntity();

        // Simulate relationship
        $member->team = $team;
        $team->members = new ArrayCollection([$member]);

        // 3. Expectation: remove and flush must be called
        $entityManager->expects($this->once())
            ->method('remove')
            ->with($team);

        $entityManager->expects($this->once())
            ->method('flush');

        // 4. Execute
        $service = new TeamService($entityManager, $repository, $security);
        $service->deleteTeam($team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
    }
}
