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
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAMemberWithTheRevokePermissionRevokes(): void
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
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $member->id));

        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::REVOKED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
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
