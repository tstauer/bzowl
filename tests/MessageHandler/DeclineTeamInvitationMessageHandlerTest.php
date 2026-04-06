<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationDeclinedEvent;
use App\Message\DeclineTeamInvitationMessage;
use App\MessageHandler\DeclineTeamInvitationMessageHandler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class DeclineTeamInvitationMessageHandlerTest extends TestCase
{
    private function createHandler(
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $eventDispatcher,
    ): DeclineTeamInvitationMessageHandler {
        return new DeclineTeamInvitationMessageHandler($entityManager, $eventDispatcher);
    }

    private function makePendingInvitation(UserEntity $invitedUser): TeamInvitationEntity
    {
        $owner = new UserEntity();
        $owner->id = 100;
        $team = new TeamEntity($owner);
        $team->id = 10;

        $invitation = new TeamInvitationEntity();
        $invitation->id = 1;
        $invitation->team = $team;
        $invitation->invitedUser = $invitedUser;
        $invitation->inviter = $owner;

        return $invitation;
    }

    public function testDispatchesDeclinedEventOnSuccess(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($user);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationDeclinedEvent::class));

        $handler = $this->createHandler($entityManager, $eventDispatcher);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::DECLINED, $invitation->status);
    }

    public function testThrowsWhenInvitationIsNotForUser(): void
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 2;
        $invitation = $this->makePendingInvitation($invitedUser);

        $wrongUser = new UserEntity();
        $wrongUser->id = 3;

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($wrongUser);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $eventDispatcher);

        $this->expectException(\RuntimeException::class);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $wrongUser->id));
    }
}
