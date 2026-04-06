<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Event\TeamInvitationCreatedEvent;
use App\Message\InviteUserToTeamMessage;
use App\MessageHandler\InviteUserToTeamMessageHandler;
use App\Repository\TeamInvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class InviteUserToTeamMessageHandlerTest extends TestCase
{
    private function createHandler(
        EntityManagerInterface $entityManager,
        TeamInvitationRepository $invitationRepository,
        EventDispatcherInterface $eventDispatcher,
    ): InviteUserToTeamMessageHandler {
        return new InviteUserToTeamMessageHandler($entityManager, $invitationRepository, $eventDispatcher);
    }

    private function makeTeamWithOwner(): array
    {
        $owner = new UserEntity();
        $owner->id = 1;
        $owner->setRoles([PermissionEnum::ROLE_ADMIN->value]);
        $team = new TeamEntity($owner);
        $team->id = 10;
        $team->members->add($owner);
        $owner->team = $team;

        return [$team, $owner];
    }

    public function testDispatchesCreatedEventOnSuccess(): void
    {
        [$team, $owner] = $this->makeTeamWithOwner();

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $teamRepo = $this->createStub(EntityRepository::class);
        $teamRepo->method('find')->willReturn($team);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturnMap([
            [$invitedUser->id, $invitedUser],
            [$owner->id, $owner],
        ]);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamEntity::class, $teamRepo],
            [UserEntity::class, $userRepo],
        ]);

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $invitationRepository->method('hasPendingInvitation')->willReturn(false);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationCreatedEvent::class));

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $owner->id)
        );
    }

    public function testThrowsWhenInviterIsNotTeamMember(): void
    {
        [$team, $owner] = $this->makeTeamWithOwner();

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        $outsider = new UserEntity();
        $outsider->id = 3;
        $outsider->team = new TeamEntity(new UserEntity());
        $outsider->team->id = 99;

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $teamRepo = $this->createStub(EntityRepository::class);
        $teamRepo->method('find')->willReturn($team);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturnMap([
            [$invitedUser->id, $invitedUser],
            [$outsider->id, $outsider],
        ]);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamEntity::class, $teamRepo],
            [UserEntity::class, $userRepo],
        ]);

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher);

        $this->expectException(RuntimeException::class);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $outsider->id)
        );
    }

    public function testThrowsWhenInvitedUserAlreadyInTeam(): void
    {
        [$team, $owner] = $this->makeTeamWithOwner();

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;
        $invitedUser->team = new TeamEntity(new UserEntity());

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $teamRepo = $this->createStub(EntityRepository::class);
        $teamRepo->method('find')->willReturn($team);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturnMap([
            [$invitedUser->id, $invitedUser],
            [$owner->id, $owner],
        ]);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamEntity::class, $teamRepo],
            [UserEntity::class, $userRepo],
        ]);

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher);

        $this->expectException(RuntimeException::class);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $owner->id)
        );
    }
}
