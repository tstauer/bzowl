<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Event\TeamDeactivatedEvent;
use App\Repository\TeamInvitationRepository;
use App\Subscriber\TeamInvitationCleanupSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TeamInvitationCleanupSubscriberTest extends TestCase
{
    public function testDeletesTheOpenInvitationsOfTheDeactivatedTeam(): void
    {
        $captain = new UserEntity();
        $team = new TeamEntity($captain);

        $repository = $this->createMock(TeamInvitationRepository::class);
        $repository->expects($this->once())
            ->method('deletePendingInvitationsForTeam')
            ->with($team)
            ->willReturn(2);

        $subscriber = new TeamInvitationCleanupSubscriber($repository, $this->createStub(LoggerInterface::class));
        $subscriber->onTeamDeactivated(new TeamDeactivatedEvent($team, $captain));
    }
}
