<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Message\InviteUserToTeamMessage;
use App\MessageHandler\InviteUserToTeamMessageHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * The invite handler against the real database. Where the team or the player
 * changes while the invite waits for the team lock, the test writes that
 * change straight to the database after the handler's copy was loaded, as the
 * website or another worker would. Each test runs in a transaction that is
 * rolled back on teardown.
 */
final class InviteUserToTeamDatabaseTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private TeamEntity $team;
    private UserEntity $captain;
    private UserEntity $player;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();

        $this->captain = $this->persistUser();
        $this->team = $this->persistTeam($this->captain);
        $this->player = $this->persistUser();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    /**
     * Anyone may be invited; whether they can join is checked when they
     * accept.
     */
    public function testAPlayerOnAnotherTeamCanBeInvited(): void
    {
        $this->player->team = $this->persistTeam($this->persistUser());
        $this->entityManager->flush();

        $this->invite();

        self::assertCount(1, $this->invitations());
    }

    /**
     * The captain deactivated the team while the invite waited for the lock.
     * Nobody can answer an invitation of a deactivated team, so none is made.
     */
    public function testAnInviteIsRefusedWhenTheTeamWasDeactivatedWhileWaitingForTheLock(): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE bzowl_team SET is_deactivated = 1, owner_id = NULL WHERE id = ?', [$this->team->id]);

        try {
            $this->invite();
            self::fail('the invite is refused');
        } catch (UnrecoverableMessageHandlingException) {
        }

        self::assertTrue($this->entityManager->isOpen(), 'the worker can go on with the next message');
        self::assertCount(0, $this->invitations());
    }

    /**
     * The player joined this very team on the website while the invite
     * waited for the lock: what the invite wanted has happened.
     */
    public function testAnInviteEndsQuietlyWhenThePlayerJoinedTheTeamWhileWaitingForTheLock(): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE bzowl_user SET team_id = ? WHERE id = ?', [$this->team->id, $this->player->id]);

        $this->invite();

        self::assertCount(0, $this->invitations());
    }

    private function invite(): void
    {
        $handler = self::getContainer()->get(InviteUserToTeamMessageHandler::class);
        $handler(new InviteUserToTeamMessage(teamId: $this->team->id, invitedUserId: $this->player->id, inviterId: $this->captain->id));
    }

    /**
     * @return TeamInvitationEntity[]
     */
    private function invitations(): array
    {
        return $this->entityManager->getRepository(TeamInvitationEntity::class)->findBy(['team' => $this->team, 'invitedUser' => $this->player]);
    }

    private function persistTeam(UserEntity $captain): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'invite-test-' . bin2hex(random_bytes(6));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'invite-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
