<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserBanEntity>
 */
class UserBanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserBanEntity::class);
    }

    /**
     * The running ban of each of these players, in one query for a whole
     * line-up. A player has at most one (UserBanService::ban()).
     *
     * @param list<UserEntity> $users
     *
     * @return array<int, UserBanEntity> keyed by the player's id
     */
    public function findRunningByUsers(array $users, DateTimeImmutable $now): array
    {
        if ($users === []) {
            return [];
        }

        $bans = $this->createQueryBuilder('b')
            ->where('b.user IN (:users)')
            ->andWhere('b.liftedAt IS NULL')
            ->andWhere('b.endsAt IS NULL OR b.endsAt > :now')
            ->setParameter('users', $users)
            ->setParameter('now', $now, 'datetime_utc_immutable')
            ->getQuery()
            ->getResult();

        $byUser = [];
        foreach ($bans as $ban) {
            $byUser[(int) $ban->user->id] = $ban;
        }

        return $byUser;
    }

    /**
     * Every ban of one player, newest first. Bans taken over from the old
     * website have no date and come last.
     *
     * @return list<UserBanEntity>
     */
    public function findHistory(UserEntity $user): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.createdBy', 'c')->addSelect('c')
            ->leftJoin('b.liftedBy', 'l')->addSelect('l')
            ->where('b.user = :user')
            ->setParameter('user', $user)
            ->addOrderBy('CASE WHEN b.createdAt IS NULL THEN 1 ELSE 0 END', 'ASC')
            ->addOrderBy('b.createdAt', 'DESC')
            ->addOrderBy('b.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The bans of the public list: running ones, and those that ended (ran
     * out or were lifted) after $since. Newest first; bans taken over from
     * the old website have no date and come after the others.
     */
    public function createListQueryBuilder(DateTimeImmutable $since): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->join('b.user', 'u')->addSelect('u')
            ->where('COALESCE(b.liftedAt, b.endsAt) IS NULL OR COALESCE(b.liftedAt, b.endsAt) > :since')
            ->setParameter('since', $since, 'datetime_utc_immutable')
            ->addOrderBy('CASE WHEN b.createdAt IS NULL THEN 1 ELSE 0 END', 'ASC')
            ->addOrderBy('b.createdAt', 'DESC')
            ->addOrderBy('b.id', 'DESC');
    }
}
