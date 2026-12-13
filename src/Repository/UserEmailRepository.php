<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserEmailEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserEmailEntity>
 */
class UserEmailRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserEmailEntity::class);
    }

    /**
     * @param list<int> $userIds
     *
     * @return list<int> those of them who have e-mails turned on
     */
    public function findIdsOfPlayersWithEmailsOn(array $userIds): array
    {
        return array_map(intval(...), $this->createQueryBuilder('e')
            ->select('IDENTITY(e.user)')
            ->where('IDENTITY(e.user) IN (:users)')
            ->andWhere('e.address IS NOT NULL')
            ->andWhere('e.onSince IS NOT NULL')
            ->setParameter('users', $userIds)
            ->getQuery()
            ->getSingleColumnResult());
    }
}
