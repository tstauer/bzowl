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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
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

    /**
     * @return array{TeamEntity, UserEntity}
     */
    private static function makeTeamWithOwner(): array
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
        [$team, $owner] = self::makeTeamWithOwner();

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

    /**
     * @return iterable<string, array{?TeamEntity, ?UserEntity, ?UserEntity, bool}>
     */
    public static function refusalsARetryCannotChange(): iterable
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        [$team, $owner] = self::makeTeamWithOwner();
        yield 'the team is gone' => [null, $invitedUser, $owner, false];

        [$team, $owner] = self::makeTeamWithOwner();
        yield 'the invited player is gone' => [$team, null, $owner, false];

        [$team] = self::makeTeamWithOwner();
        yield 'the inviter is gone' => [$team, $invitedUser, null, false];

        [$team] = self::makeTeamWithOwner();
        $outsider = new UserEntity();
        $outsider->id = 3;
        $outsider->team = new TeamEntity(new UserEntity());
        $outsider->team->id = 99;
        yield 'the inviter is not on the team' => [$team, $invitedUser, $outsider, false];

        [$team] = self::makeTeamWithOwner();
        $member = new UserEntity();
        $member->id = 3;
        $team->members->add($member);
        $member->team = $team;
        yield 'the inviter has no invite permission' => [$team, $invitedUser, $member, false];

        [$team, $owner] = self::makeTeamWithOwner();
        $playerOnATeam = new UserEntity();
        $playerOnATeam->id = 2;
        $playerOnATeam->team = new TeamEntity(new UserEntity());
        yield 'the invited player is already on a team' => [$team, $playerOnATeam, $owner, false];

        [$team, $owner] = self::makeTeamWithOwner();
        yield 'the player already has an open invitation' => [$team, $invitedUser, $owner, true];
    }

    #[DataProvider('refusalsARetryCannotChange')]
    public function testRefusesWithoutRetry(?TeamEntity $team, ?UserEntity $invitedUser, ?UserEntity $inviter, bool $hasPendingInvitation): void
    {
        $invitedUserId = $invitedUser->id ?? 2;
        $inviterId = $inviter->id ?? 1;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $teamRepo = $this->createStub(EntityRepository::class);
        $teamRepo->method('find')->willReturn($team);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturnMap([
            [$invitedUserId, $invitedUser],
            [$inviterId, $inviter],
        ]);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamEntity::class, $teamRepo],
            [UserEntity::class, $userRepo],
        ]);
        $entityManager->expects($this->never())->method('persist');

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $invitationRepository->method('hasPendingInvitation')->willReturn($hasPendingInvitation);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id ?? 10, invitedUserId: $invitedUserId, inviterId: $inviterId)
        );
    }
}
