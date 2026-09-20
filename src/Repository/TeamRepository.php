<?php

declare(strict_types=1);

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
        // Alphabetical base order; TeamService re-sorts by the derived current
        // rating (the score column is no longer read from the team table).
        return $this->findBy(['isDeactivated' => false], ['name' => 'ASC']);
    }

    public function findAllDeactivated(): array
    {
        return $this->findBy(['isDeactivated' => true], ['name' => 'ASC']);
    }

    public function hasDeactivatedTeams(): bool
    {
        $count = $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.isDeactivated = :isDeactivated')
            ->setParameter('isDeactivated', true)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }
}
