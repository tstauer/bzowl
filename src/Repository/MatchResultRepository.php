<?php

namespace App\Repository;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use DateInterval;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MatchResultRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchResultEntity::class);
    }

    /**
     * @return MatchResultEntity[]
     */
    public function getRecentMatches(int $teamId, DateInterval $interval): array
    {
        $since = new DateTimeImmutable()->sub($interval);

        $qb = $this->createQueryBuilder('r');

        // make sure the match is not lazy-loaded (avoid n+1 queries)
        $qb->addSelect('m');

        $qb->where('r.team = :team');
        $qb->setParameter('team', $teamId);

        $qb->join('r.match', 'm');
        $qb->andWhere('m.timestamp > :since');
        $qb->setParameter('since', $since);

        return $qb->getQuery()->getResult();
    }

    public function hasTeamMatches(int $teamId): bool
    {
        $count = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.team = :team')
            ->setParameter('team', $teamId)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }
}
