<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Message\AcceptTeamInvitationMessage;
use App\MessageHandler\AcceptTeamInvitationMessageHandler;
use App\Service\TeamService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Leaving and removing a member against the real database, right after the
 * player joined through an invitation. Accepting reloads the team under a
 * lock, so its member list is only loaded from the database when something
 * reads it. Loading it puts every member back on the team in memory, and
 * that must not undo the change. Each test runs in a transaction that is
 * rolled back on teardown.
 */
final class TeamServiceDatabaseTest extends KernelTestCase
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
        $this->team = new TeamEntity($this->captain);
        $this->team->name = 'leave-test-' . bin2hex(random_bytes(6));
        $this->captain->team = $this->team;
        $this->team->members->add($this->captain);
        $this->entityManager->persist($this->team);
        $this->player = $this->persistUser();

        $this->joinThroughAnInvitation();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testLeavingRightAfterJoiningSticks(): void
    {
        $this->teamService()->leaveTeam($this->player, $this->team);

        self::assertFalse($this->team->members->contains($this->player), 'the player is off the member list');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(UserEntity::class, $this->player->id)?->team, 'the player is teamless in the database');
    }

    /**
     * Works today because the membership check loads the member list first.
     * This keeps it working if that check ever stops loading the list.
     */
    public function testRemovingAMemberRightAfterTheyJoinedSticks(): void
    {
        $this->teamService()->removeMember($this->captain, $this->team, $this->player);

        self::assertFalse($this->team->members->contains($this->player), 'the player is off the member list');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(UserEntity::class, $this->player->id)?->team, 'the player is teamless in the database');
    }

    private function joinThroughAnInvitation(): void
    {
        $invitation = new TeamInvitationEntity();
        $invitation->team = $this->team;
        $invitation->inviter = $this->captain;
        $invitation->invitedUser = $this->player;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        $handler = self::getContainer()->get(AcceptTeamInvitationMessageHandler::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $this->player->id));

        self::assertSame($this->team->id, $this->player->team?->id, 'the player joined');
        $members = $this->team->members;
        self::assertTrue(
            $members instanceof PersistentCollection && !$members->isInitialized(),
            'the member list is not loaded yet, as right after accepting',
        );
    }

    private function teamService(): TeamService
    {
        return self::getContainer()->get(TeamService::class);
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'leave-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
