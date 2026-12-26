<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Message\RevokeTeamInvitationMessage;
use App\MessageHandler\RevokeTeamInvitationMessageHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * The revoke handler as the worker runs it: taken from the container, with no
 * logged-in user, and asking the real voter. Each test runs in a transaction
 * that is rolled back on teardown.
 */
final class RevokeTeamInvitationDatabaseTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheCaptainRevokesAMembersInvitation(): void
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'revoke-test-' . bin2hex(random_bytes(6));
        $this->join($captain, $team);
        $this->entityManager->persist($team);
        $member = $this->persistUser();
        $member->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        $this->join($member, $team);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $member;
        $invitation->invitedUser = $this->persistUser();
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        $handler = self::getContainer()->get(RevokeTeamInvitationMessageHandler::class);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $captain->id));

        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::REVOKED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    /**
     * The player's accept went through while the captain revoked. The player
     * is on the team now, so the revoke is refused instead of marking the
     * invitation revoked.
     */
    public function testARevokeAfterTheAcceptWentThroughIsRefused(): void
    {
        [$invitation, $captain] = $this->inviteAPlayer();
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('UPDATE bzowl_team_invitation SET status = ? WHERE id = ?', [InvitationStatusEnum::ACCEPTED->value, $invitation->id]);
        $connection->executeStatement('UPDATE bzowl_user SET team_id = ? WHERE id = ?', [$invitation->team->id, $invitation->invitedUser->id]);

        try {
            $this->revoke($invitation, $captain);
            self::fail('the revoke is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        self::assertTrue($this->entityManager->isOpen(), 'the worker can go on with the next message');
        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::ACCEPTED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    /**
     * The player declined while the captain revoked. Either way the invitation
     * is off the table: nothing to do, and the player's answer stays on record.
     */
    public function testARevokeEndsQuietlyWhenThePlayerDeclinedMeanwhile(): void
    {
        [$invitation, $captain] = $this->inviteAPlayer();
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE bzowl_team_invitation SET status = ? WHERE id = ?',
            [InvitationStatusEnum::DECLINED->value, $invitation->id],
        );

        $this->revoke($invitation, $captain);

        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::DECLINED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    private function revoke(TeamInvitationEntity $invitation, UserEntity $revoker): void
    {
        $handler = self::getContainer()->get(RevokeTeamInvitationMessageHandler::class);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $revoker->id));
    }

    /**
     * @return array{TeamInvitationEntity, UserEntity} the invitation and the captain
     */
    private function inviteAPlayer(): array
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'revoke-test-' . bin2hex(random_bytes(6));
        $this->join($captain, $team);
        $this->entityManager->persist($team);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $captain;
        $invitation->invitedUser = $this->persistUser();
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return [$invitation, $captain];
    }

    private function join(UserEntity $user, TeamEntity $team): void
    {
        $user->team = $team;
        $team->members->add($user);
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'revoke-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
