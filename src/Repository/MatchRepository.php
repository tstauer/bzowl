<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchEntity::class);
    }

    public function getMatches(int $amount, int $offset): array
    {
        $qb = $this->createQueryBuilder('m');

        // make sure the match results are not lazy-loaded (avoid n+1 queries)
        $qb->addSelect('r');

        $qb->join('m.results', 'r');
        $qb->orderBy('m.timestamp', 'DESC');

        $qb->setFirstResult($offset);
        $qb->setMaxResults($amount);

        return $qb->getQuery()->getResult();
    }
}
