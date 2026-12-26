<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Service\TeamService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Joining a team on the website against the real database. Where the player
 * changes while the join waits for the team lock, the test writes that change
 * straight to the database after the copy was loaded, as an accept in the
 * worker would. Each test runs in a transaction that is rolled back on
 * teardown.
 */
final class TeamJoinDatabaseTest extends KernelTestCase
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
     * The player's accept of another team's invitation went through while
     * they clicked Join here. A player is on one team only, so the join is
     * refused instead of moving them.
     */
    public function testJoiningIsRefusedWhenThePlayerJoinedAnotherTeamMeanwhile(): void
    {
        $team = $this->persistTeam(publiclyJoinable: true);
        $otherTeam = $this->persistTeam(publiclyJoinable: true);
        $player = $this->persistPlayer();
        $this->entityManager->getConnection()->executeStatement('UPDATE bzowl_user SET team_id = ? WHERE id = ?', [$otherTeam->id, $player->id]);

        try {
            $this->teamService()->joinTeam($player, $team);
            self::fail('the join is refused');
        } catch (AccessDeniedException) {
        }

        self::assertTrue($this->entityManager->isOpen(), 'the rest of the request can still use the database');
        $this->entityManager->clear();
        self::assertSame($otherTeam->id, $this->entityManager->find(UserEntity::class, $player->id)?->team?->id, 'the player stays on the team they joined');
    }

    /**
     * An open invitation lets a player join a team that takes invitations
     * only. Joining that way is accepting it, so the invitation must not stay
     * open with an Accept button that leads nowhere.
     */
    public function testJoiningThroughAnInvitationMarksItAccepted(): void
    {
        $team = $this->persistTeam(publiclyJoinable: false);
        $player = $this->persistPlayer();
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $team->owner;
        $invitation->invitedUser = $player;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        $this->teamService()->joinTeam($player, $team);

        $this->entityManager->clear();
        self::assertSame($team->id, $this->entityManager->find(UserEntity::class, $player->id)?->team?->id);
        $saved = $this->entityManager->find(TeamInvitationEntity::class, $invitation->id);
        self::assertSame(InvitationStatusEnum::ACCEPTED, $saved?->status);
        self::assertNotNull($saved->respondedAt);
    }

    private function teamService(): TeamService
    {
        return self::getContainer()->get(TeamService::class);
    }

    private function persistTeam(bool $publiclyJoinable): TeamEntity
    {
        $captain = $this->persistPlayer();
        $team = new TeamEntity($captain);
        $team->name = 'join-test-' . bin2hex(random_bytes(6));
        $team->isPubliclyJoinable = $publiclyJoinable;
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistPlayer(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'join-test-' . bin2hex(random_bytes(6));
        $user->setPermissions([PermissionEnum::TEAM_JOIN->value]);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
