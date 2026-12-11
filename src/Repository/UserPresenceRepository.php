<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Enum\UserStatusEnum;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserPresenceEntity>
 */
class UserPresenceRepository extends ServiceEntityRepository
{
    /** Several open tabs ping independently; one write per window is enough. */
    public const int WRITE_THROTTLE_SECONDS = 30;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserPresenceEntity::class);
    }

    /**
     * Records a heartbeat. Writes only when the stored one is older than the
     * throttle, so a burst of pings (several tabs, fast navigation) costs a
     * single read.
     */
    public function touch(UserEntity $user, DateTimeImmutable $now): void
    {
        $presence = $this->findOneBy(['user' => $user]);
        if ($presence === null) {
            $this->getEntityManager()->persist(new UserPresenceEntity($user, $now));
        } elseif ($presence->lastSeenAt <= $now->modify(sprintf('-%d seconds', self::WRITE_THROTTLE_SECONDS))) {
            $presence->lastSeenAt = $now;
        } else {
            return;
        }

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException) {
            // Two first pings raced (two tabs opened at once): the other one
            // already recorded the heartbeat — nothing left to do.
        }
    }

    /**
     * Active players with a heartbeat at or after $since, most recent first,
     * teams fetched in the same query.
     *
     * @return list<UserPresenceEntity>
     */
    public function findOnline(DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.user', 'u')
            ->addSelect('u')
            ->leftJoin('u.team', 't')
            ->addSelect('t')
            ->where('p.lastSeenAt >= :since')
            ->andWhere('u.status = :status')
            ->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('status', UserStatusEnum::ACTIVE)
            ->orderBy('p.lastSeenAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $userIds
     * @return array<int, DateTimeImmutable> user id => last heartbeat; players never seen are absent
     */
    public function lastSeenByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $seen = [];
        foreach ($this->createQueryBuilder('p')
            ->select('IDENTITY(p.user) AS userId', 'p.lastSeenAt')
            ->where('p.user IN (:ids)')
            ->setParameter('ids', $userIds)
            ->getQuery()
            ->getArrayResult() as $row) {
            $seen[(int) $row['userId']] = $row['lastSeenAt'];
        }

        return $seen;
    }

    /**
     * "Last seen" for players: the later of the last heartbeat and the last
     * login (a login is a visit too; the heartbeat only runs while a tab is
     * open). One query for all of them.
     *
     * @param iterable<UserEntity> $users
     * @return array<int, DateTimeImmutable> user id => last seen; players never seen are absent
     */
    public function lastSeen(iterable $users): array
    {
        $byId = [];
        foreach ($users as $user) {
            if ($user->id !== null) {
                $byId[$user->id] = $user;
            }
        }
        $heartbeats = $this->lastSeenByUser(array_keys($byId));

        $seen = [];
        foreach ($byId as $id => $user) {
            $times = array_filter([$heartbeats[$id] ?? null, $user->lastLoginAt]);
            if ($times !== []) {
                $seen[$id] = max($times);
            }
        }

        return $seen;
    }

    public function countOnline(DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.user)')
            ->join('p.user', 'u')
            ->where('p.lastSeenAt >= :since')
            ->andWhere('u.status = :status')
            ->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('status', UserStatusEnum::ACTIVE)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
