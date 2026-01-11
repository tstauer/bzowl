<?php

namespace App\Repository;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\Collection;
use Doctrine\Persistence\ManagerRegistry;

class TeamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TeamEntity::class);
    }

    public function findAllActive(): array
    {
        return $this->findBy([], ['score' => 'DESC']);
    }
}
