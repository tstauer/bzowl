<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Event\TeamInvitationRevokedEvent;
use App\Message\RevokeTeamInvitationMessage;
use App\MessageHandler\RevokeTeamInvitationMessageHandler;
use App\Repository\TeamInvitationRepository;
use App\Security\TeamInvitationVoter;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class RevokeTeamInvitationMessageHandlerTest extends TestCase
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
    ): RevokeTeamInvitationMessageHandler {
        // The real voter decides, as it does for the Revoke button, so these
        // tests also show that the website and the worker agree.
        $authorizationChecker = new AuthorizationChecker(
            new TokenStorage(),
            new AccessDecisionManager([new TeamInvitationVoter()]),
        );

        return new RevokeTeamInvitationMessageHandler(
            $entityManager,
            $this->invitationRepository,
            $eventDispatcher,
            $authorizationChecker,
            $logger ?? $this->createStub(LoggerInterface::class),
        );
    }

    private static function makeUser(int $id): UserEntity
    {
        $user = new UserEntity();
        $user->id = $id;

        return $user;
    }

    private static function join(UserEntity $user, TeamEntity $team): UserEntity
    {
        $team->members->add($user);
        $user->team = $team;

        return $user;
    }

    private static function makePendingInvitation(UserEntity $captain): TeamInvitationEntity
    {
        $team = new TeamEntity($captain);
        $team->id = 10;
        self::join($captain, $team);

        $invitation = new TeamInvitationEntity();
        $invitation->id = 1;
        $invitation->team = $team;
        $invitation->invitedUser = self::makeUser(2);
        $invitation->inviter = $captain;

        return $invitation;
    }

    /**
     * An entity manager that finds the given revoker, and runs a transaction
     * like Doctrine does: the work, then one save. The invitation is found
     * once before and once again under the lock, after $whileWaiting ran:
     * what another worker saved in the meantime. With $goneUnderTheLock the
     * second read finds nothing, as when another worker deleted it.
     */
    private function entityManagerFinding(
        ?TeamInvitationEntity $invitation,
        ?UserEntity $revoker,
        ?\Closure $whileWaiting = null,
        bool $goneUnderTheLock = false,
    ): EntityManagerInterface {
        $repository = $this->createStub(TeamInvitationRepository::class);
        $repository->method('find')->willReturn($invitation);
        $repository->method('findFresh')->willReturnCallback(static function () use ($invitation, $whileWaiting, $goneUnderTheLock): ?TeamInvitationEntity {
            if ($whileWaiting !== null) {
                $whileWaiting();
            }

            return $goneUnderTheLock ? null : $invitation;
        });
        $this->invitationRepository = $repository;

        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($revoker);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        /** @var EntityManagerInterface&Stub $entityManager */
        $entityManager->method('getRepository')->willReturnMap([
            [UserEntity::class, $userRepo],
        ]);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static fn(callable $func): mixed => $func($entityManager),
        );

        return $entityManager;
    }

    private function assertRevokedBy(UserEntity $revoker, TeamInvitationEntity $invitation): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationRevokedEvent::class));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $revoker), $eventDispatcher);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $revoker->id));

        $this->assertSame(InvitationStatusEnum::REVOKED, $invitation->status);
        $this->assertNotNull($invitation->respondedAt);
    }

    public function testCaptainRevokes(): void
    {
        $captain = self::makeUser(1);

        $this->assertRevokedBy($captain, self::makePendingInvitation($captain));
    }

    public function testAdminRevokes(): void
    {
        $invitation = self::makePendingInvitation(self::makeUser(1));
        $admin = self::makeUser(4);
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        $this->assertRevokedBy($admin, $invitation);
    }

    /**
     * An accept or a decline changes the invitation under the team lock, so
     * the revoke waits for that lock and then reads the invitation again
     * (the cleanup after deactivating may have deleted it without the lock).
     */
    public function testLocksTheTeamAndThenReadsTheInvitationAgain(): void
    {
        $captain = self::makeUser(1);
        $invitation = self::makePendingInvitation($captain);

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
        $userRepo->method('find')->willReturn($captain);
        $entityManager->method('getRepository')->willReturn($userRepo);
        $repository = $this->createStub(TeamInvitationRepository::class);
        $repository->method('find')->willReturn($invitation);
        $repository->method('findFresh')->willReturnCallback(function () use ($invitation, &$inTransaction, &$steps): TeamInvitationEntity {
            $this->assertTrue($inTransaction, 'read again inside the transaction');
            $steps[] = ['the invitation read again', null];

            return $invitation;
        });
        $this->invitationRepository = $repository;

        $handler = $this->createHandler($entityManager, $this->createStub(EventDispatcherInterface::class));
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $captain->id));

        $this->assertSame(
            [[$invitation->team, LockMode::PESSIMISTIC_WRITE], ['the invitation read again', null]],
            $steps,
        );
    }

    /**
     * @return iterable<string, array{?TeamInvitationEntity, ?UserEntity}>
     */
    public static function alreadyOver(): iterable
    {
        $revoked = self::makePendingInvitation(self::makeUser(1));
        $revoked->status = InvitationStatusEnum::REVOKED;
        yield 'it is already revoked' => [$revoked, $revoked->team->owner];

        $declined = self::makePendingInvitation(self::makeUser(1));
        $declined->status = InvitationStatusEnum::DECLINED;
        yield 'the player declined it' => [$declined, $declined->team->owner];

        // Deleted meanwhile, for example when the team was deactivated.
        yield 'the invitation is gone' => [null, self::makeUser(1)];

        // Nothing is left to revoke, so who asked does not matter.
        yield 'the invitation and the revoker are gone' => [null, null];
    }

    /**
     * The same revoke twice (a double click, or a message handled again), or
     * the player declined meanwhile: the invitation is off the table either
     * way, so it ends without an error, without a second event, and without
     * changing who ended it.
     */
    #[DataProvider('alreadyOver')]
    public function testEndsQuietlyWhenThereIsNothingLeftToRevoke(?TeamInvitationEntity $invitation, ?UserEntity $revoker): void
    {
        $status = $invitation?->status;
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $revoker), $eventDispatcher, $logger);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id ?? 1, revokerId: $revoker->id ?? 3));

        $this->assertSame($status, $invitation?->status);
    }

    /**
     * The player declined while this revoke waited for the team lock.
     */
    public function testEndsQuietlyWhenThePlayerDeclinedWhileWaitingForTheLock(): void
    {
        $captain = self::makeUser(1);
        $invitation = self::makePendingInvitation($captain);
        $whileWaiting = static function () use ($invitation): void {
            $invitation->status = InvitationStatusEnum::DECLINED;
        };
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $captain, $whileWaiting), $eventDispatcher, $logger);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $captain->id));

        $this->assertSame(InvitationStatusEnum::DECLINED, $invitation->status);
    }

    /**
     * The cleanup on deactivating the team deleted the invitation while this
     * revoke waited for the team lock.
     */
    public function testEndsQuietlyWhenTheInvitationWasDeletedWhileWaitingForTheLock(): void
    {
        $captain = self::makeUser(1);
        $invitation = self::makePendingInvitation($captain);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $captain, goneUnderTheLock: true), $eventDispatcher, $logger);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $captain->id));

        $this->assertSame(InvitationStatusEnum::PENDING, $invitation->status, 'nothing was marked on the stale copy');
    }

    /**
     * @return iterable<string, array{TeamInvitationEntity, ?UserEntity}>
     */
    public static function refusalsARetryCannotChange(): iterable
    {
        yield 'the revoker is gone' => [self::makePendingInvitation(self::makeUser(1)), null];

        // The player is on the team now; marking it revoked would be wrong.
        $accepted = self::makePendingInvitation(self::makeUser(1));
        $accepted->status = InvitationStatusEnum::ACCEPTED;
        yield 'the invitation was accepted' => [$accepted, $accepted->team->owner];

        $invitation = self::makePendingInvitation(self::makeUser(1));
        yield 'a member without the revoke permission' => [$invitation, self::join(self::makeUser(3), $invitation->team)];

        // Only the captain or an admin (design/daylight README "Player page:
        // last seen, time zone, joined, invite"), whatever a member's permissions.
        $invitation = self::makePendingInvitation(self::makeUser(1));
        $member = self::join(self::makeUser(3), $invitation->team);
        $member->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        yield 'a member with the revoke permission' => [$invitation, $member];

        $outsider = self::makeUser(5);
        $outsider->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        yield 'a player of another team with the revoke permission' => [self::makePendingInvitation(self::makeUser(1)), $outsider];
    }

    #[DataProvider('refusalsARetryCannotChange')]
    public function testRefusesWithoutRetry(TeamInvitationEntity $invitation, ?UserEntity $revoker): void
    {
        $status = $invitation->status;
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $revoker), $eventDispatcher);

        try {
            $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $revoker->id ?? 3));
            $this->fail('the revoke is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        $this->assertSame($status, $invitation->status);
    }
}
