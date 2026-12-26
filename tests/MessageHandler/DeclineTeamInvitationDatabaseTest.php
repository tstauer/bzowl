<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Message\DeclineTeamInvitationMessage;
use App\MessageHandler\DeclineTeamInvitationMessageHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * The decline handler against the real database, while another worker saves
 * its own answer to the same invitation: the test writes that answer straight
 * to the database after the handler's copy was loaded, as the other worker
 * would. Each test runs in a transaction that is rolled back on teardown.
 */
final class DeclineTeamInvitationDatabaseTest extends KernelTestCase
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

    /**
     * The player clicked Accept and then Decline; the accept went through
     * first. The decline must not mark the invitation declined while the
     * player is on the team.
     */
    public function testADeclineAfterTheAcceptWentThroughLeavesItAccepted(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('UPDATE bzowl_team_invitation SET status = ? WHERE id = ?', [InvitationStatusEnum::ACCEPTED->value, $invitation->id]);
        $connection->executeStatement('UPDATE bzowl_user SET team_id = ? WHERE id = ?', [$invitation->team->id, $player->id]);

        try {
            $this->decline($invitation, $player);
            self::fail('the decline is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        self::assertTrue($this->entityManager->isOpen(), 'the worker can go on with the next message');
        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::ACCEPTED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    /**
     * The captain revoked the invitation while the player declined it. The
     * player wanted it gone, and it is: nothing to do, and the record keeps
     * who ended it first.
     */
    public function testADeclineEndsQuietlyWhenTheCaptainRevokedItMeanwhile(): void
    {
        [$invitation, $player] = $this->invitePlayer();
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE bzowl_team_invitation SET status = ? WHERE id = ?',
            [InvitationStatusEnum::REVOKED->value, $invitation->id],
        );

        $this->decline($invitation, $player);

        $this->entityManager->clear();
        self::assertSame(InvitationStatusEnum::REVOKED, $this->entityManager->find(TeamInvitationEntity::class, $invitation->id)?->status);
    }

    private function decline(TeamInvitationEntity $invitation, UserEntity $player): void
    {
        $handler = self::getContainer()->get(DeclineTeamInvitationMessageHandler::class);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $player->id));
    }

    /**
     * @return array{TeamInvitationEntity, UserEntity}
     */
    private function invitePlayer(): array
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'decline-test-' . bin2hex(random_bytes(6));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $player = $this->persistUser();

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
        $user->username = 'decline-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
