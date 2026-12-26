<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Repository\TeamInvitationRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The expiry checks compare against "now": they must agree with the stored
 * UTC instants even when PHP runs in another default timezone than the
 * process that wrote the invitation. Each test runs in a transaction that is
 * rolled back on teardown.
 */
final class TeamInvitationRepositoryTest extends KernelTestCase
{
    use DefaultTimezoneTrait;

    private EntityManagerInterface $entityManager;
    private TeamInvitationRepository $repository;
    private TeamEntity $team;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(TeamInvitationEntity::class);
        $this->entityManager->beginTransaction();

        $this->team = $this->createTeam();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testPendingInvitationsForTeamSkipExpiredOnesWhateverTheDefaultTimezone(): void
    {
        $valid = $this->invite('+1 hour');
        $this->invite('-1 hour');

        $this->useDefaultTimezone(self::FAR_FROM_UTC);
        $pending = $this->repository->findPendingInvitationsForTeam($this->team);

        self::assertSame([$valid->id], array_map(static fn(TeamInvitationEntity $i): ?int => $i->id, $pending));
    }

    public function testHasPendingInvitationIgnoresExpiredOnesWhateverTheDefaultTimezone(): void
    {
        $valid = $this->invite('+1 hour');
        $expired = $this->invite('-1 hour');

        $this->useDefaultTimezone(self::FAR_FROM_UTC);

        self::assertTrue($this->repository->hasPendingInvitation($this->team, $valid->invitedUser));
        self::assertFalse($this->repository->hasPendingInvitation($this->team, $expired->invitedUser));
    }

    public function testDeleteExpiredInvitationsKeepsValidOnesWhateverTheDefaultTimezone(): void
    {
        $valid = $this->invite('+1 hour');
        $expired = $this->invite('-1 hour');
        $validId = $valid->id;
        $expiredId = $expired->id;

        $this->useDefaultTimezone(self::FAR_FROM_UTC);
        $this->repository->deleteExpiredInvitations();
        $this->entityManager->clear();

        self::assertNotNull($this->repository->find($validId));
        self::assertNull($this->repository->find($expiredId));
    }

    public function testPendingInvitationsForUserListsOnlyOpenOnesNewestFirst(): void
    {
        $user = $this->createUser();
        $older = $this->invite('+1 hour', $user, $this->createTeam());
        $older->createdAt = new DateTimeImmutable('-2 days');
        $newer = $this->invite('+1 hour', $user, $this->createTeam());
        $newer->createdAt = new DateTimeImmutable('-1 day');
        $this->invite('-1 hour', $user, $this->createTeam());
        $declined = $this->invite('+1 hour', $user, $this->createTeam());
        $declined->status = InvitationStatusEnum::DECLINED;
        $this->invite('+1 hour');
        $this->entityManager->flush();

        $pending = $this->repository->findPendingInvitationsForUser($user);

        self::assertSame([$newer->id, $older->id], array_map(static fn(TeamInvitationEntity $i): ?int => $i->id, $pending));
    }

    /**
     * Nobody can answer an invitation of a deactivated team, so the overview
     * leaves it out. Set directly: deactivating through the website deletes
     * the open invitations as well (TeamInvitationCleanupSubscriber).
     */
    public function testAnInvitationOfADeactivatedTeamIsNotListed(): void
    {
        $user = $this->createUser();
        $open = $this->invite('+1 hour', $user, $this->createTeam());
        $deactivated = $this->createTeam();
        $this->invite('+1 hour', $user, $deactivated);
        $deactivated->isDeactivated = true;
        $this->entityManager->flush();

        $pending = $this->repository->findPendingInvitationsForUser($user);

        self::assertSame([$open->id], array_map(static fn(TeamInvitationEntity $i): ?int => $i->id, $pending));
    }

    /**
     * An old link says why the invitation ended: the team's latest one to
     * the player, also when it was declined, revoked, or expired. A team may
     * invite again after a decline, so there can be several.
     */
    public function testTheLatestInvitationIsTheNewestOfTheTeamToThePlayer(): void
    {
        $user = $this->createUser();
        $declined = $this->invite('+1 hour', $user);
        $declined->status = InvitationStatusEnum::DECLINED;
        $declined->createdAt = new DateTimeImmutable('-3 days');
        $expired = $this->invite('-1 hour', $user);
        $expired->createdAt = new DateTimeImmutable('-1 day');
        $this->invite('+1 hour', $user, $this->createTeam());
        $this->entityManager->flush();

        self::assertSame($expired->id, $this->repository->findLatestInvitation($this->team, $user)?->id);
        self::assertNull($this->repository->findLatestInvitation($this->team, $this->createUser()));
    }

    public function testTheLatestInvitationOfTheSameMomentIsTheLastSaved(): void
    {
        $user = $this->createUser();
        $first = $this->invite('+1 hour', $user);
        $first->status = InvitationStatusEnum::REVOKED;
        $second = $this->invite('+1 hour', $user);
        $second->createdAt = $first->createdAt;
        $this->entityManager->flush();

        self::assertSame($second->id, $this->repository->findLatestInvitation($this->team, $user)?->id);
    }

    /**
     * A deactivated team leaves no invitation open, expired ones included:
     * they would only block inviting the same player again later.
     */
    public function testDeletePendingInvitationsForTeamRemovesOnlyItsOpenOnes(): void
    {
        $open = $this->invite('+1 hour');
        $expired = $this->invite('-1 hour');
        $declined = $this->invite('+1 hour');
        $declined->status = InvitationStatusEnum::DECLINED;
        $ofAnotherTeam = $this->invite('+1 hour', null, $this->createTeam());
        $this->entityManager->flush();
        $openId = $open->id;
        $expiredId = $expired->id;
        $declinedId = $declined->id;
        $ofAnotherTeamId = $ofAnotherTeam->id;

        $deleted = $this->repository->deletePendingInvitationsForTeam($this->team);
        $this->entityManager->clear();

        self::assertSame(2, $deleted);
        self::assertNull($this->repository->find($openId));
        self::assertNull($this->repository->find($expiredId));
        self::assertNotNull($this->repository->find($declinedId), 'an answered invitation stays');
        self::assertNotNull($this->repository->find($ofAnotherTeamId), 'other teams keep theirs');
    }

    public function testFindPendingInvitationSkipsExpiredAndAnsweredOnes(): void
    {
        $player = $this->createUser();
        $this->invite('-1 hour', $player);
        $declined = $this->invite('+1 hour', $player);
        $declined->status = InvitationStatusEnum::DECLINED;
        $open = $this->invite('+1 hour', $player);
        $this->entityManager->flush();

        self::assertSame($open, $this->repository->findPendingInvitation($this->team, $player));
        self::assertNull($this->repository->findPendingInvitation($this->team, $this->createUser()));
    }

    /**
     * Another worker answered the invitation while this one waited for the
     * team lock. Reading it again must show that, not the copy this process
     * loaded earlier.
     */
    public function testFindFreshShowsWhatAnotherProcessSaved(): void
    {
        $invitation = $this->invite('+1 hour');
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE bzowl_team_invitation SET status = ? WHERE id = ?',
            [InvitationStatusEnum::DECLINED->value, $invitation->id],
        );

        $fresh = $this->repository->findFresh($invitation->id);

        self::assertSame($invitation, $fresh, 'the object this process already holds, brought up to date');
        self::assertSame(InvitationStatusEnum::DECLINED, $invitation->status);
    }

    /**
     * Another worker deleted the invitation (a withdrawn accept, the cleanup
     * after a deactivation) while this one waited for the team lock.
     */
    public function testFindFreshFindsNothingOnceAnotherProcessDeletedIt(): void
    {
        $invitation = $this->invite('+1 hour');
        $this->entityManager->getConnection()->executeStatement('DELETE FROM bzowl_team_invitation WHERE id = ?', [$invitation->id]);

        self::assertNull($this->repository->findFresh($invitation->id));
    }

    /**
     * An invitation written by a process running in UTC, expiring relative to now.
     */
    private function invite(string $expiresIn, ?UserEntity $invitedUser = null, ?TeamEntity $team = null): TeamInvitationEntity
    {
        $team ??= $this->team;
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $team->owner;
        $invitation->invitedUser = $invitedUser ?? $this->createUser();
        $invitation->expiresAt = new DateTimeImmutable($expiresIn, new DateTimeZone('UTC'));
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    private function createTeam(): TeamEntity
    {
        $team = new TeamEntity($this->createUser());
        $team->name = 'invitation-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function createUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'invitation-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
