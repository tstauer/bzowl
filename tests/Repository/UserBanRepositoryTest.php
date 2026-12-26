<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Repository\UserBanRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The bans the line-up check and the player page ask for. Each test runs in
 * a transaction that is rolled back on teardown.
 */
final class UserBanRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private UserBanRepository $repository;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = $this->entityManager->getRepository(UserBanEntity::class);
        $this->entityManager->beginTransaction();
        $this->now = new DateTimeImmutable('2030-01-01 12:00:00 UTC');
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testFindsTheRunningBanOfEachPlayerInOneGo(): void
    {
        $banned = $this->createUser();
        $noEnd = $this->createUser();
        $ranOut = $this->createUser();
        $lifted = $this->createUser();
        $free = $this->createUser();
        $this->ban($banned, '+1 week');
        $this->ban($noEnd, null);
        $this->ban($ranOut, '-1 second');
        $this->ban($lifted, '+1 week')->lift($banned, $this->now->modify('-1 minute'));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $running = $this->repository->findRunningByUsers([$banned, $noEnd, $ranOut, $lifted, $free], $this->now);

        self::assertEqualsCanonicalizing([$banned->id, $noEnd->id], array_keys($running));
        self::assertSame('Reason for ' . $banned->username, $running[$banned->id]->reason);
    }

    public function testNoPlayersAskNothing(): void
    {
        self::assertSame([], $this->repository->findRunningByUsers([], $this->now));
    }

    public function testTheHistoryOfAPlayerIsNewestFirstWithTakenOverBansLast(): void
    {
        $player = $this->createUser();
        $old = new UserBanEntity($player, 'Banned on the old website.', null, null, null);
        $old->lift($player, $this->now->modify('-2 years'));
        $this->entityManager->persist($old);
        $first = $this->ban($player, '-1 year');
        $first->createdAt = $this->now->modify('-13 months');
        $second = $this->ban($player, '+1 week');
        $this->entityManager->flush();

        $history = $this->repository->findHistory($player);

        self::assertSame([$second->id, $first->id, $old->id], array_map(static fn(UserBanEntity $b): ?int => $b->id, $history));
    }

    private function ban(UserEntity $user, ?string $ends): UserBanEntity
    {
        $ban = new UserBanEntity($user, 'Reason for ' . $user->username, $user, $this->now->modify('-1 day'),
            $ends === null ? null : $this->now->modify($ends));
        $this->entityManager->persist($ban);

        return $ban;
    }

    private function createUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'ban-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
