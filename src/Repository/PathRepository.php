<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PathEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class PathRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PathEntity::class);
    }

    /** In any case, as MySQL compares: "/rules/" is "/Rules/". */
    public function findByRequestPath(string $path): ?PathEntity
    {
        return $this->createQueryBuilder('p')
            ->where('LOWER(p.requestPath) = :path')
            ->setParameter('path', mb_strtolower($path))
            ->orderBy('p.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findAllActive(): array
    {
        return $this->findBy([], ['requestPath' => 'ASC']);
    }
}
