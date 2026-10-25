<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationAcceptedEvent;
use App\Event\TeamInvitationWithdrawnEvent;
use App\Message\AcceptTeamInvitationMessage;
use App\MessageHandler\AcceptTeamInvitationMessageHandler;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class AcceptTeamInvitationMessageHandlerTest extends TestCase
{
    private function createHandler(
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $eventDispatcher,
    ): AcceptTeamInvitationMessageHandler {
        return new AcceptTeamInvitationMessageHandler($entityManager, $eventDispatcher, $this->createStub(LoggerInterface::class));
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

    /**
     * An entity manager that finds the given invitation and user, and runs a
     * transaction like Doctrine does: the work, then one save.
     */
    private function entityManagerFinding(?TeamInvitationEntity $invitation, ?UserEntity $user, ?EntityManagerInterface $entityManager = null): EntityManagerInterface
    {
        $entityManager ??= $this->createStub(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($user);
        /** @var EntityManagerInterface&Stub $entityManager */
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager): mixed {
                $result = $func($entityManager);
                $entityManager->flush();

                return $result;
            },
        );

        return $entityManager;
    }

    public function testDispatchesAcceptedEventOnSuccess(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationAcceptedEvent::class));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user), $eventDispatcher);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::ACCEPTED, $invitation->status);
        $this->assertSame($invitation->team, $user->team);
    }

    /**
     * Deactivating locks the same team row, so whichever comes second sees
     * the other's change instead of a stale team.
     */
    public function testLocksAndReloadsTheTeamInsideTheTransaction(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);

        $inTransaction = false;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnCallback(function (string $class) use ($invitation, $user): EntityRepository {
            $repository = $this->createStub(EntityRepository::class);
            $repository->method('find')->willReturn($class === TeamInvitationEntity::class ? $invitation : $user);

            return $repository;
        });
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager, &$inTransaction): mixed {
                $inTransaction = true;
                $result = $func($entityManager);
                $inTransaction = false;

                return $result;
            },
        );
        $entityManager->expects($this->once())
            ->method('refresh')
            ->with($invitation->team, LockMode::PESSIMISTIC_WRITE)
            ->willReturnCallback(function () use (&$inTransaction): void {
                $this->assertTrue($inTransaction, 'a row lock only holds inside a transaction');
            });

        $handler = $this->createHandler($entityManager, $this->createStub(EventDispatcherInterface::class));
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));
    }

    /**
     * The team was deactivated after the player clicked Accept. They do not
     * join it: the invitation is withdrawn (deleted, like the cleanup on
     * deactivation does), they are told why, and the message is done, with
     * nothing to retry.
     */
    public function testWithdrawsTheInvitationOfADeactivatedTeamAndTellsThePlayer(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);
        $invitation->team->isDeactivated = true;
        $invitation->team->owner = null;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('remove')->with($invitation);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(fn(object $event): bool => $event instanceof TeamInvitationWithdrawnEvent && $event->invitation === $invitation));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, $entityManager), $eventDispatcher);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertNull($user->team, 'the player stays teamless');
        $this->assertSame(InvitationStatusEnum::PENDING, $invitation->status, 'never marked revoked, which an older revoked invitation would block');
    }

    public function testDoesNotRetryWhenTheInvitationIsGone(): void
    {
        $user = new UserEntity();
        $user->id = 2;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding(null, $user), $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: 1, userId: $user->id));
    }

    public function testDoesNotRetryWhenTheInvitationIsNoLongerPending(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);
        $invitation->status = InvitationStatusEnum::DECLINED;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user), $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));
    }

    public function testThrowsWhenInvitationIsNotForUser(): void
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 2;
        $invitation = $this->makePendingInvitation($invitedUser);

        $wrongUser = new UserEntity();
        $wrongUser->id = 3;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $wrongUser), $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $wrongUser->id));
    }

    public function testThrowsWhenUserAlreadyInTeam(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $user->team = new TeamEntity(new UserEntity());
        $invitation = $this->makePendingInvitation($user);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user), $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));
    }
}
