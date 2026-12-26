<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Event\TeamInvitationCreatedEvent;
use App\Message\InviteUserToTeamMessage;
use App\MessageHandler\InviteUserToTeamMessageHandler;
use App\Repository\TeamInvitationRepository;
use App\Service\TeamInvitationGuard;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class InviteUserToTeamMessageHandlerTest extends TestCase
{
    private function createHandler(
        EntityManagerInterface $entityManager,
        TeamInvitationRepository $invitationRepository,
        EventDispatcherInterface $eventDispatcher,
        ?LoggerInterface $logger = null,
    ): InviteUserToTeamMessageHandler {
        return new InviteUserToTeamMessageHandler($entityManager, $invitationRepository, $eventDispatcher, $logger ?? $this->createStub(LoggerInterface::class), new TeamInvitationGuard());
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
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn(callable $func): mixed => $func($entityManager),
        );

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $invitationRepository->method('hasPendingInvitation')->willReturn(false);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(static fn (object $event): bool => $event instanceof TeamInvitationCreatedEvent && $event->note === 'Thursdays, 20:00'));

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $owner->id, note: 'Thursdays, 20:00')
        );
    }

    /**
     * Two invitations for the same player at the same moment: the second
     * waits for the team row and then sees the first one's invitation. So the
     * check for an open invitation and the save both happen under the lock.
     */
    public function testChecksAndSavesWhileTheTeamIsLocked(): void
    {
        [$team, $owner] = self::makeTeamWithOwner();

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        /** @var bool $inTransaction The stubbed transaction below switches it. */
        $inTransaction = false;
        $locked = false;
        $entityManager = $this->createMock(EntityManagerInterface::class);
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
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager, &$inTransaction, &$locked): mixed {
                $inTransaction = true;
                $result = $func($entityManager);
                $inTransaction = false;
                $locked = false;

                return $result;
            },
        );
        $refreshes = [];
        $entityManager->expects($this->exactly(2))
            ->method('refresh')
            ->willReturnCallback(function (object $entity, mixed $lockMode = null) use (&$inTransaction, &$locked, &$refreshes): void {
                $this->assertTrue($inTransaction, 'a row lock only holds inside a transaction');
                $refreshes[] = [$entity, $lockMode];
                $locked = true;
            });
        $entityManager->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(TeamInvitationEntity::class))
            ->willReturnCallback(function () use (&$locked): void {
                $this->assertTrue($locked, 'saved before the lock is released');
            });

        $invitationRepository = $this->createMock(TeamInvitationRepository::class);
        $invitationRepository->expects($this->once())
            ->method('hasPendingInvitation')
            ->willReturnCallback(function () use (&$locked): bool {
                $this->assertTrue($locked, 'checked under the lock, so an invitation saved meanwhile counts');

                return false;
            });

        $handler = $this->createHandler($entityManager, $invitationRepository, $this->createStub(EventDispatcherInterface::class));
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $owner->id)
        );

        $this->assertSame(
            [$team, $invitedUser],
            array_column($refreshes, 0),
            'the team row is locked first, then the player is read again: they may have joined it meanwhile',
        );
        $this->assertSame(LockMode::PESSIMISTIC_WRITE, $refreshes[0][1], 'the team row is locked');
        $this->assertNotSame(LockMode::PESSIMISTIC_WRITE, $refreshes[1][1], 'the player is only read');
    }

    /**
     * @return iterable<string, array{?TeamEntity, ?UserEntity, ?UserEntity}>
     */
    public static function refusalsARetryCannotChange(): iterable
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        [$team, $owner] = self::makeTeamWithOwner();
        yield 'the team is gone' => [null, $invitedUser, $owner];

        [$team, $owner] = self::makeTeamWithOwner();
        yield 'the invited player is gone' => [$team, null, $owner];

        [$team] = self::makeTeamWithOwner();
        yield 'the inviter is gone' => [$team, $invitedUser, null];

        [$team] = self::makeTeamWithOwner();
        $outsider = new UserEntity();
        $outsider->id = 3;
        $outsider->team = new TeamEntity(new UserEntity());
        $outsider->team->id = 99;
        yield 'the inviter is not on the team' => [$team, $invitedUser, $outsider];

        [$team] = self::makeTeamWithOwner();
        $member = new UserEntity();
        $member->id = 3;
        $team->members->add($member);
        $member->team = $team;
        yield 'the inviter has no invite permission' => [$team, $invitedUser, $member];

        // Nobody can answer an invitation of a deactivated team.
        [$team, $owner] = self::makeTeamWithOwner();
        $team->isDeactivated = true;
        yield 'the team is deactivated' => [$team, $invitedUser, $owner];

        // Only active players are invited, as on the player page (the user, 2026-11-06).
        foreach ([UserStatusEnum::LOGIN_DISABLED, UserStatusEnum::DELETED] as $status) {
            [$team, $owner] = self::makeTeamWithOwner();
            $inactive = new UserEntity();
            $inactive->id = 2;
            $inactive->status = $status;
            yield 'the invited player is ' . $status->value => [$team, $inactive, $owner];
        }
    }

    /**
     * The same invite twice (a double click, or a message handled again): the
     * team's open invitation is already there, so it ends without an error,
     * without a second invitation, and without a second event.
     */
    public function testEndsQuietlyWhenTheTeamAlreadyInvitedThePlayer(): void
    {
        [$team, $owner] = self::makeTeamWithOwner();
        $invitedUser = new UserEntity();
        $invitedUser->id = 2;

        $entityManager = $this->createMock(EntityManagerInterface::class);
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
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn(callable $func): mixed => $func($entityManager),
        );
        $entityManager->expects($this->never())->method('persist');

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $invitationRepository->method('hasPendingInvitation')->willReturn(true);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher, $logger);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $owner->id)
        );
    }

    /**
     * Deactivating takes the captain off the team too: the reason the worker
     * records is the deactivation, the same one the inviter's page names.
     */
    public function testADeactivatedTeamIsTheReasonEvenAfterItsCaptainLeft(): void
    {
        [$team, $owner] = self::makeTeamWithOwner();
        $team->isDeactivated = true;
        $team->members->removeElement($owner);
        $owner->team = null;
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
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn(callable $func): mixed => $func($entityManager),
        );

        $handler = $this->createHandler($entityManager, $this->createStub(TeamInvitationRepository::class), $this->createStub(EventDispatcherInterface::class));

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $this->expectExceptionMessage('team_deactivated');
        $handler(new InviteUserToTeamMessage(teamId: $team->id, invitedUserId: $invitedUser->id, inviterId: $owner->id));
    }

    #[DataProvider('refusalsARetryCannotChange')]
    public function testRefusesWithoutRetry(?TeamEntity $team, ?UserEntity $invitedUser, ?UserEntity $inviter): void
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
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn(callable $func): mixed => $func($entityManager),
        );
        $entityManager->expects($this->never())->method('persist');

        $invitationRepository = $this->createStub(TeamInvitationRepository::class);
        $invitationRepository->method('hasPendingInvitation')->willReturn(false);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $invitationRepository, $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(
            new InviteUserToTeamMessage(teamId: $team->id ?? 10, invitedUserId: $invitedUserId, inviterId: $inviterId)
        );
    }
}
