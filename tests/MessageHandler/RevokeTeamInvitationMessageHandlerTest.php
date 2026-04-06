<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationRevokedEvent;
use App\Message\RevokeTeamInvitationMessage;
use App\MessageHandler\RevokeTeamInvitationMessageHandler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class RevokeTeamInvitationMessageHandlerTest extends TestCase
{
    private function createHandler(
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $eventDispatcher,
    ): RevokeTeamInvitationMessageHandler {
        return new RevokeTeamInvitationMessageHandler($entityManager, $eventDispatcher);
    }

    private function makePendingInvitation(UserEntity $owner): TeamInvitationEntity
    {
        $team = new TeamEntity($owner);
        $team->id = 10;

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        $invitation = new TeamInvitationEntity();
        $invitation->id = 1;
        $invitation->team = $team;
        $invitation->invitedUser = $invitedUser;
        $invitation->inviter = $owner;

        return $invitation;
    }

    public function testDispatchesRevokedEventOnSuccess(): void
    {
        $owner = new UserEntity();
        $owner->id = 1;
        $invitation = $this->makePendingInvitation($owner);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($owner);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationRevokedEvent::class));

        $handler = $this->createHandler($entityManager, $eventDispatcher);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $owner->id));

        $this->assertSame(InvitationStatusEnum::REVOKED, $invitation->status);
    }

    public function testThrowsWhenRevokerIsNotOwner(): void
    {
        $owner = new UserEntity();
        $owner->id = 1;
        $invitation = $this->makePendingInvitation($owner);

        $nonOwner = new UserEntity();
        $nonOwner->id = 3;

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($nonOwner);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $eventDispatcher);

        $this->expectException(\RuntimeException::class);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $nonOwner->id));
    }
}
