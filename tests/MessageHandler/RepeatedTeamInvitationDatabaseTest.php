<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Message\AcceptTeamInvitationMessage;
use App\Message\DeclineTeamInvitationMessage;
use App\Message\InviteUserToTeamMessage;
use App\Message\RevokeTeamInvitationMessage;
use App\MessageHandler\AcceptTeamInvitationMessageHandler;
use App\MessageHandler\DeclineTeamInvitationMessageHandler;
use App\MessageHandler\InviteUserToTeamMessageHandler;
use App\MessageHandler\RevokeTeamInvitationMessageHandler;
use App\Repository\TeamInvitationRepository;
use App\Service\TeamService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A team can invite the same player again and again, and the player can give
 * the same answer more than once (decline twice, join, leave, and join again).
 * Only one open invitation per team and player is allowed at a time. The
 * handlers run against the real database. Each test runs in a transaction that
 * is rolled back on teardown.
 */
final class RepeatedTeamInvitationDatabaseTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private TeamEntity $team;
    private UserEntity $captain;
    private UserEntity $player;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();

        $this->captain = $this->persistUser();
        $this->team = new TeamEntity($this->captain);
        $this->team->name = 'repeat-test-' . bin2hex(random_bytes(6));
        $this->captain->team = $this->team;
        $this->team->members->add($this->captain);
        $this->entityManager->persist($this->team);
        $this->player = $this->persistUser();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    /**
     * Nobody answered within the 7 days, so the invitation no longer counts
     * as open, and the captain may invite the player again.
     */
    public function testInvitingAgainAfterAnInvitationExpiredUnanswered(): void
    {
        $this->invite();
        $this->invitations()[0]->expiresAt = new DateTimeImmutable('-1 hour');
        $this->entityManager->flush();

        $this->invite();

        $invitations = $this->invitations();
        self::assertCount(2, $invitations);
        self::assertTrue($invitations[1]->isPending(), 'the new invitation is open');
        self::assertTrue($this->invitationRepository()->hasPendingInvitation($this->team, $this->player));
    }

    public function testDecliningASecondInvitationFromTheSameTeam(): void
    {
        $this->invite();
        $this->decline($this->invitations()[0]);
        $this->invite();

        $this->decline($this->invitations()[1]);

        self::assertSame(
            [InvitationStatusEnum::DECLINED, InvitationStatusEnum::DECLINED],
            array_map(static fn(TeamInvitationEntity $i): InvitationStatusEnum => $i->status, $this->invitations()),
        );
    }

    public function testRevokingASecondInvitationToTheSamePlayer(): void
    {
        $this->invite();
        $this->revoke($this->invitations()[0]);
        $this->invite();

        $this->revoke($this->invitations()[1]);

        self::assertSame(
            [InvitationStatusEnum::REVOKED, InvitationStatusEnum::REVOKED],
            array_map(static fn(TeamInvitationEntity $i): InvitationStatusEnum => $i->status, $this->invitations()),
        );
    }

    /**
     * The player joins, leaves, is invited again, and joins again.
     */
    public function testAcceptingAgainAfterLeavingTheTeam(): void
    {
        $this->invite();
        $this->accept($this->invitations()[0]);
        self::getContainer()->get(TeamService::class)->leaveTeam($this->player, $this->team);
        $this->invite();

        $this->accept($this->invitations()[1]);

        self::assertSame($this->team->id, $this->player->team?->id, 'the player is on the team again');
        self::assertSame(
            [InvitationStatusEnum::ACCEPTED, InvitationStatusEnum::ACCEPTED],
            array_map(static fn(TeamInvitationEntity $i): InvitationStatusEnum => $i->status, $this->invitations()),
        );
    }

    /**
     * A double click sends the same action twice, and the worker may also
     * handle a message again. The second time there is nothing left to do,
     * so it must end without an error: an error would put it in the failed
     * queue, which the admins have to look through.
     */
    public function testTheSameInviteTwiceLeavesOneInvitation(): void
    {
        $this->invite();
        $this->invite();

        self::assertCount(1, $this->invitations());
    }

    public function testTheSameAcceptTwiceEndsQuietly(): void
    {
        $this->invite();
        $invitation = $this->invitations()[0];
        $this->accept($invitation);

        $this->accept($invitation);

        self::assertSame($this->team->id, $this->player->team?->id);
        self::assertSame(InvitationStatusEnum::ACCEPTED, $invitation->status);
    }

    public function testTheSameDeclineTwiceEndsQuietly(): void
    {
        $this->invite();
        $invitation = $this->invitations()[0];
        $this->decline($invitation);

        $this->decline($invitation);

        self::assertSame(InvitationStatusEnum::DECLINED, $invitation->status);
    }

    public function testTheSameRevokeTwiceEndsQuietly(): void
    {
        $this->invite();
        $invitation = $this->invitations()[0];
        $this->revoke($invitation);

        $this->revoke($invitation);

        self::assertSame(InvitationStatusEnum::REVOKED, $invitation->status);
    }

    private function invite(): void
    {
        $handler = self::getContainer()->get(InviteUserToTeamMessageHandler::class);
        $handler(new InviteUserToTeamMessage(teamId: $this->team->id, invitedUserId: $this->player->id, inviterId: $this->captain->id));
    }

    private function decline(TeamInvitationEntity $invitation): void
    {
        $handler = self::getContainer()->get(DeclineTeamInvitationMessageHandler::class);
        $handler(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $this->player->id));
    }

    private function revoke(TeamInvitationEntity $invitation): void
    {
        $handler = self::getContainer()->get(RevokeTeamInvitationMessageHandler::class);
        $handler(new RevokeTeamInvitationMessage(invitationId: $invitation->id, revokerId: $this->captain->id));
    }

    private function accept(TeamInvitationEntity $invitation): void
    {
        $handler = self::getContainer()->get(AcceptTeamInvitationMessageHandler::class);
        $handler(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $this->player->id));
    }

    /**
     * The team's invitations to the player, oldest first.
     *
     * @return TeamInvitationEntity[]
     */
    private function invitations(): array
    {
        return $this->invitationRepository()->findBy(['team' => $this->team, 'invitedUser' => $this->player], ['id' => 'ASC']);
    }

    private function invitationRepository(): TeamInvitationRepository
    {
        return $this->entityManager->getRepository(TeamInvitationEntity::class);
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'repeat-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
