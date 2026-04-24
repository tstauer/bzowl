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

    public function findByRequestPath(string $path): ?PathEntity
    {
        return $this->findOneBy(['requestPath' => $path]);
    }

    public function findAllActive(): array
    {
        return $this->findBy([], ['requestPath' => 'ASC']);
    }
}
