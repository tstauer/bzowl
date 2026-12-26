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
use App\Repository\TeamInvitationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class DeclineTeamInvitationMessageHandlerTest extends TestCase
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
    ): DeclineTeamInvitationMessageHandler {
        return new DeclineTeamInvitationMessageHandler(
            $entityManager,
            $this->invitationRepository,
            $eventDispatcher,
            $logger ?? $this->createStub(LoggerInterface::class),
        );
    }

    private static function makePendingInvitation(UserEntity $invitedUser): TeamInvitationEntity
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

    private static function makeUser(int $id): UserEntity
    {
        $user = new UserEntity();
        $user->id = $id;

        return $user;
    }

    /**
     * An entity manager that finds the given player, and runs a transaction
     * like Doctrine does: the work, then one save. The invitation is found
     * once before and once again under the lock, after $whileWaiting ran:
     * what another worker saved in the meantime. With $goneUnderTheLock the
     * second read finds nothing, as when another worker deleted it.
     */
    private function entityManagerFinding(
        ?TeamInvitationEntity $invitation,
        ?UserEntity $user,
        ?EntityManagerInterface $entityManager = null,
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

    public function testDispatchesDeclinedEventOnSuccess(): void
    {
        $user = self::makeUser(2);
        $invitation = self::makePendingInvitation($user);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationDeclinedEvent::class));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user), $eventDispatcher);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::DECLINED, $invitation->status);
        $this->assertNotNull($invitation->respondedAt);
    }

    /**
     * An accept or a revoke changes the invitation under the team lock, so
     * the decline waits for that lock and then reads the invitation again
     * (the cleanup after deactivating may have deleted it without the lock).
     */
    public function testLocksTheTeamAndThenReadsTheInvitationAgain(): void
    {
        $user = self::makeUser(2);
        $invitation = self::makePendingInvitation($user);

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
        $repository = $this->createStub(TeamInvitationRepository::class);
        $repository->method('find')->willReturn($invitation);
        $repository->method('findFresh')->willReturnCallback(function () use ($invitation, &$inTransaction, &$steps): TeamInvitationEntity {
            $this->assertTrue($inTransaction, 'read again inside the transaction');
            $steps[] = ['the invitation read again', null];

            return $invitation;
        });
        $this->invitationRepository = $repository;

        $handler = $this->createHandler($entityManager, $this->createStub(EventDispatcherInterface::class));
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(
            [[$invitation->team, LockMode::PESSIMISTIC_WRITE], ['the invitation read again', null]],
            $steps,
        );
    }

    /**
     * @return iterable<string, array{TeamInvitationEntity}>
     */
    public static function alreadyOver(): iterable
    {
        $declined = self::makePendingInvitation(self::makeUser(2));
        $declined->status = InvitationStatusEnum::DECLINED;
        yield 'it is already declined' => [$declined];

        $revoked = self::makePendingInvitation(self::makeUser(2));
        $revoked->status = InvitationStatusEnum::REVOKED;
        yield 'the captain revoked it' => [$revoked];

        $expired = self::makePendingInvitation(self::makeUser(2));
        $expired->expiresAt = new DateTimeImmutable('-1 hour');
        yield 'it expired' => [$expired];
    }

    /**
     * The same decline twice (a double click, or a message handled again),
     * or the invitation ended some other way meanwhile: the player wanted it
     * off the table, and it is. It ends without an error, without a second
     * event, and without changing who ended it.
     */
    #[DataProvider('alreadyOver')]
    public function testEndsQuietlyWhenTheInvitationIsAlreadyOver(TeamInvitationEntity $invitation): void
    {
        $status = $invitation->status;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $user = $invitation->invitedUser;
        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, $entityManager), $eventDispatcher, $logger);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame($status, $invitation->status);
    }

    /**
     * The captain revoked while this decline waited for the team lock.
     */
    public function testEndsQuietlyWhenTheInvitationEndedWhileWaitingForTheLock(): void
    {
        $user = self::makeUser(2);
        $invitation = self::makePendingInvitation($user);
        $whileWaiting = static function () use ($invitation): void {
            $invitation->status = InvitationStatusEnum::REVOKED;
        };
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, null, $whileWaiting), $eventDispatcher, $logger);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::REVOKED, $invitation->status);
    }

    /**
     * Deleted after the click, for example by the cleanup on deactivating the
     * team: nothing is left to decline. The notice keeps a trace in case the
     * id was wrong.
     */
    #[DataProvider('whenTheInvitationIsGone')]
    public function testEndsQuietlyWhenTheInvitationIsGone(bool $goneBefore): void
    {
        $user = self::makeUser(2);
        $invitation = $goneBefore ? null : self::makePendingInvitation($user);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('notice')
            ->with($this->anything(), $this->callback(static fn(array $context): bool => $context['invitationId'] === 1));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user, goneUnderTheLock: true), $eventDispatcher, $logger);
        $handler(new DeclineTeamInvitationMessage(invitationId: 1, userId: $user->id));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function whenTheInvitationIsGone(): iterable
    {
        yield 'before the handler starts' => [true];
        yield 'while it waits for the lock' => [false];
    }

    /**
     * @return iterable<string, array{TeamInvitationEntity, ?UserEntity}>
     */
    public static function refusalsARetryCannotChange(): iterable
    {
        $user = self::makeUser(2);

        yield 'the player is gone' => [self::makePendingInvitation($user), null];

        yield 'the invitation is for another player' => [self::makePendingInvitation($user), self::makeUser(3)];

        // The player is on the team now; marking it declined would be wrong.
        $accepted = self::makePendingInvitation($user);
        $accepted->status = InvitationStatusEnum::ACCEPTED;
        yield 'the invitation was accepted' => [$accepted, $user];
    }

    #[DataProvider('refusalsARetryCannotChange')]
    public function testRefusesWithoutRetry(TeamInvitationEntity $invitation, ?UserEntity $user): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $user), $eventDispatcher);

        try {
            $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id ?? 2));
            $this->fail('the decline is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        $this->assertNotSame(InvitationStatusEnum::DECLINED, $invitation->status);
    }
}
