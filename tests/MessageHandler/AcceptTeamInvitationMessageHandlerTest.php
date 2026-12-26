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
use App\Repository\TeamInvitationRepository;
use App\Security\TeamInvitationVoter;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class AcceptTeamInvitationMessageHandlerTest extends TestCase
{
    private TeamInvitationRepository $invitationRepository;

    /**
     * Call it after entityManagerFinding(), which sets up the invitation
     * repository.
     */
    private function createHandler(
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $eventDispatcher,
        ?LoggerInterface $logger = null,
    ): AcceptTeamInvitationMessageHandler {
        // The real voter decides, as it does for the Accept button, so these
        // tests also show that the website and the worker agree.
        $authorizationChecker = new AuthorizationChecker(
            new TokenStorage(),
            new AccessDecisionManager([new TeamInvitationVoter()]),
        );

        return new AcceptTeamInvitationMessageHandler(
            $entityManager,
            $this->invitationRepository,
            $eventDispatcher,
            $authorizationChecker,
            $logger ?? $this->createStub(LoggerInterface::class),
        );
    }

    /**
     * Finds the invitation, and finds it again under the lock, after running
     * $whileWaiting: what another worker saved in the meantime.
     */
    private function repositoryFinding(?TeamInvitationEntity $invitation, ?\Closure $whileWaiting = null): TeamInvitationRepository
    {
        $repository = $this->createStub(TeamInvitationRepository::class);
        $repository->method('find')->willReturn($invitation);
        $repository->method('findFresh')->willReturnCallback(static function () use ($invitation, $whileWaiting): ?TeamInvitationEntity {
            if ($whileWaiting !== null) {
                $whileWaiting();
            }

            return $invitation;
        });

        return $repository;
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
    private function entityManagerFinding(
        ?TeamInvitationEntity $invitation,
        ?UserEntity $user,
        ?EntityManagerInterface $entityManager = null,
        ?\Closure $whileWaiting = null,
    ): EntityManagerInterface {
        $this->invitationRepository = $this->repositoryFinding($invitation, $whileWaiting);
        $entityManager ??= $this->createStub(EntityManagerInterface::class);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($user);
        /** @var EntityManagerInterface&Stub $entityManager */
        $entityManager->method('getRepository')->willReturnMap([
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
     * Declining, revoking, and deactivating lock the team row, and joining
     * another team changes the player's row, so whichever comes second sees
     * the other's change. Team first, then player, then the invitation is
     * read again (the cleanup after deactivating may have deleted it).
     */
    public function testLocksTheTeamAndThePlayerAndThenReadsTheInvitationAgain(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);

        /** @var bool $inTransaction The stubbed transaction below switches it. */
        $inTransaction = false;
        $steps = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager, &$inTransaction): mixed {
                $inTransaction = true;
                $result = $func($entityManager);
                $inTransaction = false;

                return $result;
            },
        );
        $entityManager->method('refresh')->willReturnCallback(
            function (object $entity, mixed $lockMode = null) use (&$inTransaction, &$steps): void {
                $this->assertTrue($inTransaction, 'locked inside the transaction');
                $steps[] = [$entity, $lockMode];
            },
        );
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($user);
        $entityManager->method('getRepository')->willReturn($userRepo);
        $this->invitationRepository = $this->repositoryFinding($invitation, function () use (&$inTransaction, &$steps): void {
            $this->assertTrue($inTransaction, 'read again inside the transaction');
            $steps[] = ['the invitation read again', null];
        });

        $handler = $this->createHandler($entityManager, $this->createStub(EventDispatcherInterface::class));
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(
            [
                [$invitation->team, LockMode::PESSIMISTIC_WRITE],
                [$user, LockMode::PESSIMISTIC_WRITE],
                ['the invitation read again', null],
            ],
            $steps,
        );
    }

    /**
     * The same accept twice (a double click, or a message handled again):
     * the player is already on the team, so there is nothing left to do. It
     * ends without an error, so nothing lands in the failed queue, and
     * without a second event, so nobody is told twice.
     */
    public function testEndsQuietlyWhenThePlayerAlreadyAcceptedIt(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);
        $invitation->status = InvitationStatusEnum::ACCEPTED;
        $user->team = $invitation->team;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('wrapInTransaction');
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, $entityManager), $eventDispatcher, $logger);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::ACCEPTED, $invitation->status);
        $this->assertSame($invitation->team, $user->team);
    }

    /**
     * Two workers handle the same accept at once. The second waits for the
     * team row, and by then the first has accepted. It decides on what it
     * reloads under the lock, so it ends quietly instead of accepting again.
     */
    public function testDecidesOnWhatItReloadsUnderTheLock(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);

        // What the first worker saved while this one waited.
        $whileWaiting = static function () use ($invitation, $user): void {
            $invitation->status = InvitationStatusEnum::ACCEPTED;
            $user->team = $invitation->team;
        };
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');
        $logger->expects($this->never())->method('notice');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, null, $whileWaiting), $eventDispatcher, $logger);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::ACCEPTED, $invitation->status);
    }

    /**
     * Accepted once, then left the team: a late repeat of the accept must not
     * put the player back, so it is refused like any other answered invitation.
     */
    public function testRefusesAnAcceptedInvitationWhenThePlayerIsNoLongerOnTheTeam(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);
        $invitation->status = InvitationStatusEnum::ACCEPTED;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user), $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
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
        $this->assertSame(InvitationStatusEnum::PENDING, $invitation->status, 'deleted, not marked revoked');
    }

    /**
     * The invitation was deleted after the click: the cleanup on deactivating
     * the team, or a first accept that withdrew it. The id always came from an
     * invitation that existed, so there is nothing left to do and nothing for
     * an admin to look at. The notice keeps a trace in case the id was wrong.
     */
    public function testEndsQuietlyWhenTheInvitationIsGone(): void
    {
        $user = new UserEntity();
        $user->id = 2;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('notice')
            ->with($this->anything(), $this->callback(static fn(array $context): bool => $context['invitationId'] === 1));

        $handler = $this->createHandler($this->entityManagerFinding(null, $user), $eventDispatcher, $logger);
        $handler(new AcceptTeamInvitationMessage(invitationId: 1, userId: $user->id));
    }

    /**
     * Doctrine clears the id of a deleted entity, so the log must use the id
     * from before the delete.
     */
    public function testTheNoticeOfAWithdrawnInvitationNamesIt(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = $this->makePendingInvitation($user);
        $invitation->team->isDeactivated = true;
        $invitation->team->owner = null;

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('remove')->willReturnCallback(static function (object $entity): void {
            $entity->id = null;
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('notice')
            ->with($this->anything(), $this->callback(static fn(array $context): bool => $context['invitationId'] === 1));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, $entityManager), $this->createStub(EventDispatcherInterface::class), $logger);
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
