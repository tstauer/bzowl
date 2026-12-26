<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Enum\UserStatusEnum;
use App\Repository\UserPresenceRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Presence heartbeats: the upsert with its write throttle and the online
 * window query behind "Online now". Timestamps sit in 2030 so fixture or
 * leftover rows never fall into the tested windows. Each test runs in a
 * transaction that is rolled back on teardown.
 */
final class UserPresenceRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private UserPresenceRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(UserPresenceEntity::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testFirstHeartbeatCreatesThePresence(): void
    {
        $user = $this->createUser();
        $now = new DateTimeImmutable('2030-01-01 12:00:00');

        $this->repository->touch($user, $now);

        self::assertEquals($now, $this->reloadPresence($user)->lastSeenAt);
    }

    public function testHeartbeatsWithinTheThrottleDoNotWrite(): void
    {
        $user = $this->createUser();
        $first = new DateTimeImmutable('2030-01-01 12:00:00');
        $this->repository->touch($user, $first);

        $this->repository->touch($user, $first->modify('+20 seconds'));

        self::assertEquals($first, $this->reloadPresence($user)->lastSeenAt);
    }

    public function testHeartbeatAfterTheThrottleMovesTheTimestamp(): void
    {
        $user = $this->createUser();
        $first = new DateTimeImmutable('2030-01-01 12:00:00');
        $this->repository->touch($user, $first);

        $later = $first->modify('+' . UserPresenceRepository::WRITE_THROTTLE_SECONDS . ' seconds');
        $this->repository->touch($user, $later);

        self::assertEquals($later, $this->reloadPresence($user)->lastSeenAt);
    }

    public function testFindOnlineReturnsRecentActivePlayersMostRecentFirst(): void
    {
        $since = new DateTimeImmutable('2030-01-01 12:00:00');
        $early = $this->createUser();
        $late = $this->createUser();
        $stale = $this->createUser();
        $disabled = $this->createUser(UserStatusEnum::LOGIN_DISABLED);

        $this->repository->touch($early, $since);
        $this->repository->touch($late, $since->modify('+2 minutes'));
        $this->repository->touch($stale, $since->modify('-1 second'));
        $this->repository->touch($disabled, $since->modify('+1 minute'));

        $online = array_map(static fn(UserPresenceEntity $p): ?int => $p->user->id, $this->repository->findOnline($since));

        self::assertSame([$late->id, $early->id], $online);
        self::assertSame(2, $this->repository->countOnline($since));
    }

    public function testOnlineWindowComparesInstantsNotWallClockTimes(): void
    {
        $recent = $this->createUser();
        $stale = $this->createUser();
        $this->repository->touch($recent, new DateTimeImmutable('2030-01-01T12:00:00Z'));
        $this->repository->touch($stale, new DateTimeImmutable('2030-01-01T11:59:59Z'));

        // 13:00 at +01:00 is 12:00 UTC.
        $since = new DateTimeImmutable('2030-01-01T13:00:00+01:00');
        $online = array_map(static fn(UserPresenceEntity $p): ?int => $p->user->id, $this->repository->findOnline($since));

        self::assertSame([$recent->id], $online);
        self::assertSame(1, $this->repository->countOnline($since));
    }

    private function createUser(UserStatusEnum $status = UserStatusEnum::ACTIVE): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'presence-test-' . bin2hex(random_bytes(6));
        $user->status = $status;
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function reloadPresence(UserEntity $user): UserPresenceEntity
    {
        $this->entityManager->clear();
        $presence = $this->repository->findOneBy(['user' => $user->id]);
        self::assertNotNull($presence);

        return $presence;
    }
}
