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
use App\Security\TeamInvitationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class RevokeTeamInvitationMessageHandlerTest extends TestCase
{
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

        return new RevokeTeamInvitationMessageHandler($entityManager, $eventDispatcher, $authorizationChecker, $logger ?? $this->createStub(LoggerInterface::class));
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
     * An entity manager that finds the given invitation and revoker, and
     * expects one save when the revoke goes through, none when it is refused.
     */
    private function entityManagerFinding(?TeamInvitationEntity $invitation, ?UserEntity $revoker, bool $saves): EntityManagerInterface
    {
        $invitationRepo = $this->createStub(EntityRepository::class);
        $invitationRepo->method('find')->willReturn($invitation);
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('find')->willReturn($revoker);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnMap([
            [TeamInvitationEntity::class, $invitationRepo],
            [UserEntity::class, $userRepo],
        ]);
        $entityManager->expects($saves ? $this->once() : $this->never())->method('flush');

        return $entityManager;
    }

    private function assertRevokedBy(UserEntity $revoker, TeamInvitationEntity $invitation): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(TeamInvitationRevokedEvent::class));

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $revoker, saves: true), $eventDispatcher);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $revoker->id));

        $this->assertSame(InvitationStatusEnum::REVOKED, $invitation->status);
        $this->assertNotNull($invitation->respondedAt);
    }

    public function testCaptainRevokes(): void
    {
        $captain = self::makeUser(1);

        $this->assertRevokedBy($captain, self::makePendingInvitation($captain));
    }

    public function testMemberWithRevokePermissionRevokes(): void
    {
        $invitation = self::makePendingInvitation(self::makeUser(1));
        $member = self::join(self::makeUser(3), $invitation->team);
        $member->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);

        $this->assertRevokedBy($member, $invitation);
    }

    public function testAdminRevokes(): void
    {
        $invitation = self::makePendingInvitation(self::makeUser(1));
        $admin = self::makeUser(4);
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        $this->assertRevokedBy($admin, $invitation);
    }

    /**
     * @return iterable<string, array{?TeamInvitationEntity, ?UserEntity}>
     */
    public static function alreadyRevoked(): iterable
    {
        $revoked = self::makePendingInvitation(self::makeUser(1));
        $revoked->status = InvitationStatusEnum::REVOKED;
        yield 'it is already revoked' => [$revoked, $revoked->team->owner];

        // Deleted meanwhile, for example when the team was deactivated.
        yield 'the invitation is gone' => [null, self::makeUser(1)];

        // Nothing is left to revoke, so who asked does not matter.
        yield 'the invitation and the revoker are gone' => [null, null];
    }

    /**
     * The same revoke twice (a double click, or a message handled again):
     * the invitation is no longer open either way, so it ends without an
     * error and without a second event.
     */
    #[DataProvider('alreadyRevoked')]
    public function testEndsQuietlyWhenThereIsNothingLeftToRevoke(?TeamInvitationEntity $invitation, ?UserEntity $revoker): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $revoker, saves: false), $eventDispatcher, $logger);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id ?? 1, revokerId: $revoker->id ?? 3));

        if ($invitation !== null) {
            $this->assertSame(InvitationStatusEnum::REVOKED, $invitation->status);
        }
    }

    /**
     * @return iterable<string, array{?TeamInvitationEntity, ?UserEntity}>
     */
    public static function refusalsARetryCannotChange(): iterable
    {
        yield 'the revoker is gone' => [self::makePendingInvitation(self::makeUser(1)), null];

        $answered = self::makePendingInvitation(self::makeUser(1));
        $answered->status = InvitationStatusEnum::DECLINED;
        yield 'the invitation is no longer pending' => [$answered, $answered->team->owner];

        $invitation = self::makePendingInvitation(self::makeUser(1));
        yield 'a member without the revoke permission' => [$invitation, self::join(self::makeUser(3), $invitation->team)];

        $outsider = self::makeUser(5);
        $outsider->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        yield 'a player of another team with the revoke permission' => [self::makePendingInvitation(self::makeUser(1)), $outsider];
    }

    #[DataProvider('refusalsARetryCannotChange')]
    public function testRefusesWithoutRetry(?TeamInvitationEntity $invitation, ?UserEntity $revoker): void
    {
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $handler = $this->createHandler($this->entityManagerFinding($invitation, $revoker, saves: false), $eventDispatcher);

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id ?? 1, revokerId: $revoker->id ?? 3));
    }
}
