<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Message\AcceptTeamInvitationMessage;
use App\MessageHandler\AcceptTeamInvitationMessageHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * The accept handler against the real database: the lock, the reload, and the
 * transaction go through Doctrine itself. Each test runs in a transaction that
 * is rolled back on teardown.
 */
final class AcceptTeamInvitationDatabaseTest extends KernelTestCase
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

    public function testAcceptingJoinsTheTeam(): void
    {
        [$invitation, $player] = $this->invitePlayer();

        $this->accept($invitation, $player);

        $this->entityManager->clear();
        self::assertSame($invitation->team->id, $this->entityManager->find(UserEntity::class, $player->id)?->team?->id);
        self::assertSame(InvitationStatusEnum::ACCEPTED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    /**
     * The team was deactivated after the player clicked Accept; an older
     * revoked invitation to the same player must not get in the way.
     */
    public function testAcceptingAnInvitationOfADeactivatedTeamWithdrawsItAndTellsThePlayer(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $team = $invitation->team;
        $team->isDeactivated = true;
        $team->owner = null;
        $this->entityManager->flush();
        $invitationId = $invitation->id;

        $this->accept($invitation, $player);

        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(UserEntity::class, $player->id)?->team, 'the player stays teamless');
        self::assertNull($this->entityManager->find(TeamInvitationEntity::class, $invitationId), 'the invitation is gone');
        $messages = $this->entityManager->getRepository(MessageEntity::class)->findBy(['subject' => sprintf('%s was deactivated', $team->name)]);
        self::assertCount(1, $messages, 'the player is told why');
    }

    /**
     * Two accepts of an invitation of a deactivated team at the same moment:
     * the first withdrew it (deleted it and told the player) while the second
     * waited for the team lock, still holding the invitation it loaded before.
     * The second must not tell the player again.
     */
    public function testAnInvitationDeletedWhileWaitingForTheLockSendsNoSecondMessage(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $team = $invitation->team;
        $team->isDeactivated = true;
        $team->owner = null;
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement('DELETE FROM bzowl_team_invitation WHERE id = ?', [$invitation->id]);

        $this->accept($invitation, $player);

        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(UserEntity::class, $player->id)?->team, 'the player stays teamless');
        $messages = $this->entityManager->getRepository(MessageEntity::class)->findBy(['subject' => sprintf('%s was deactivated', $team->name)]);
        self::assertCount(0, $messages, 'the first accept already told the player');
    }

    /**
     * The captain's revoke went through while the accept waited for the team
     * lock. The player must not join a team that took the invitation back.
     */
    public function testAcceptingIsRefusedWhenTheInvitationWasRevokedWhileWaitingForTheLock(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE bzowl_team_invitation SET status = ? WHERE id = ?',
            [InvitationStatusEnum::REVOKED->value, $invitation->id],
        );

        try {
            $this->accept($invitation, $player);
            self::fail('the accept is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        self::assertTrue($this->entityManager->isOpen(), 'the worker can go on with the next message');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(UserEntity::class, $player->id)?->team, 'the player stays teamless');
        self::assertSame(InvitationStatusEnum::REVOKED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    /**
     * The player joined another team on the website while the accept waited
     * for the lock. A player is on one team only, so the accept is refused
     * instead of moving them.
     */
    public function testAcceptingIsRefusedWhenThePlayerJoinedAnotherTeamWhileWaitingForTheLock(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $otherTeam = new TeamEntity($this->persistUser());
        $otherTeam->name = 'accept-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($otherTeam);
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement('UPDATE bzowl_user SET team_id = ? WHERE id = ?', [$otherTeam->id, $player->id]);

        try {
            $this->accept($invitation, $player);
            self::fail('the accept is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        self::assertTrue($this->entityManager->isOpen(), 'the worker can go on with the next message');
        $this->entityManager->clear();
        self::assertSame($otherTeam->id, $this->entityManager->find(UserEntity::class, $player->id)?->team?->id, 'the player stays on the team they joined');
        self::assertSame(InvitationStatusEnum::PENDING, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    /**
     * The player declined in another tab while this accept waited for the
     * lock, and the team was deactivated as well. Their answer stands: the
     * invitation is not withdrawn, and nobody tells them the team is gone.
     */
    public function testAnInvitationDeclinedWhileWaitingIsNotWithdrawnWhenTheTeamWasDeactivated(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $team = $invitation->team;
        $team->isDeactivated = true;
        $team->owner = null;
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE bzowl_team_invitation SET status = ? WHERE id = ?',
            [InvitationStatusEnum::DECLINED->value, $invitation->id],
        );

        try {
            $this->accept($invitation, $player);
            self::fail('the accept is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::DECLINED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status, 'the answer stays on record');
        $messages = $this->entityManager->getRepository(MessageEntity::class)->findBy(['subject' => sprintf('%s was deactivated', $team->name)]);
        self::assertCount(0, $messages);
    }

    private function accept(TeamInvitationEntity $invitation, UserEntity $player): void
    {
        $handler = self::getContainer()->get(AcceptTeamInvitationMessageHandler::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $player->id));
    }

    /**
     * @return array{TeamInvitationEntity, UserEntity}
     */
    private function invitePlayer(): array
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'accept-test-' . bin2hex(random_bytes(6));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $player = $this->persistUser();

        $earlier = new TeamInvitationEntity();
        $earlier->team = $team;
        $earlier->inviter = $captain;
        $earlier->invitedUser = $player;
        $earlier->status = InvitationStatusEnum::REVOKED;
        $this->entityManager->persist($earlier);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $captain;
        $invitation->invitedUser = $player;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return [$invitation, $player];
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'accept-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
