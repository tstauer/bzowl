<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserEntity::class);
    }

    /**
     * One page of the active players, oldest account first. The team is
     * fetched in the same query (ManyToOne, so the limit stays row-exact) —
     * the list shows it for every player.
     *
     * @return list<UserEntity>
     */
    public function findActivePage(int $limit, int $offset): array
    {
        return $this->createQueryBuilder('u')
            ->leftJoin('u.team', 't')
            ->addSelect('t')
            ->where('u.status = :status')
            ->setParameter('status', UserStatusEnum::ACTIVE)
            ->orderBy('u.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countActive(): int
    {
        return $this->count(['status' => UserStatusEnum::ACTIVE]);
    }
}
