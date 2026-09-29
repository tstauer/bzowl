<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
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
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->repository = $this->entityManager->getRepository(TeamInvitationEntity::class);
        $this->entityManager->beginTransaction();

        $this->team = new TeamEntity($this->createUser());
        $this->team->name = 'invitation-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($this->team);
        $this->entityManager->flush();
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

    /**
     * An invitation written by a process running in UTC, expiring relative to now.
     */
    private function invite(string $expiresIn): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->team = $this->team;
        $invitation->inviter = $this->team->owner;
        $invitation->invitedUser = $this->createUser();
        $invitation->expiresAt = new DateTimeImmutable($expiresIn, new DateTimeZone('UTC'));
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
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
