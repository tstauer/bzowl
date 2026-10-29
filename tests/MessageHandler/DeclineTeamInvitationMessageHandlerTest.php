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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class DeclineTeamInvitationMessageHandlerTest extends TestCase
{
    private function createHandler(
        EntityManagerInterface $entityManager,
        EventDispatcherInterface $eventDispatcher,
        ?LoggerInterface $logger = null,
    ): DeclineTeamInvitationMessageHandler {
        return new DeclineTeamInvitationMessageHandler($entityManager, $eventDispatcher, $logger ?? $this->createStub(LoggerInterface::class));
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

    public function testDispatchesDeclinedEventOnSuccess(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = self::makePendingInvitation($user);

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

    /**
     * The same decline twice (a double click, or a message handled again):
     * it is already declined, so it ends without an error and without a
     * second event.
     */
    public function testEndsQuietlyWhenTheInvitationWasAlreadyDeclined(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $invitation = self::makePendingInvitation($user);
        $invitation->status = InvitationStatusEnum::DECLINED;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($user);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);
        $entityManager->expects($this->never())->method('flush');
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($entityManager, $eventDispatcher, $logger);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

        $this->assertSame(InvitationStatusEnum::DECLINED, $invitation->status);
    }

    /**
     * @return iterable<string, array{?TeamInvitationEntity, ?UserEntity}>
     */
    public static function refusalsARetryCannotChange(): iterable
    {
        $user = new UserEntity();
        $user->id = 2;
        yield 'the invitation is gone' => [null, $user];

        yield 'the player is gone' => [self::makePendingInvitation($user), null];

        $wrongUser = new UserEntity();
        $wrongUser->id = 3;
        yield 'the invitation is for another player' => [self::makePendingInvitation($user), $wrongUser];

        $answered = self::makePendingInvitation($user);
        $answered->status = InvitationStatusEnum::ACCEPTED;
        yield 'the invitation is no longer pending' => [$answered, $user];
    }

    #[DataProvider('refusalsARetryCannotChange')]
    public function testRefusesWithoutRetry(?TeamInvitationEntity $invitation, ?UserEntity $user): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($user);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);
        $entityManager->expects($this->never())->method('flush');

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($entityManager, $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id ?? 1, userId: $user->id ?? 2));
    }
}
