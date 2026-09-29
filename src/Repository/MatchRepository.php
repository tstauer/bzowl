<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchEntity;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

class MatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchEntity::class);
    }

    /**
     * One page of the match list, newest first. Ties on the kickoff time fall
     * back to the recording order, so page boundaries are stable.
     *
     * @return list<MatchEntity>
     */
    public function findListPage(int $limit, int $offset): array
    {
        $query = $this->createQueryBuilder('m')
            // fetch-join everything the list view data reads (avoid n+1 queries)
            ->addSelect('r', 't', 'p', 'u', 'e')
            ->join('m.results', 'r')
            ->join('r.team', 't')
            ->leftJoin('r.participations', 'p')
            ->leftJoin('p.user', 'u')
            ->leftJoin('m.lastModifiedBy', 'e')
            ->orderBy('m.timestamp', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery();

        // A plain LIMIT would count joined rows, not matches: the paginator
        // selects the page's match ids first, then hydrates them in full.
        return iterator_to_array(new Paginator($query, fetchJoinCollection: true), false);
    }

    /** Matches the list can show (a match without results is not listed). */
    public function countListed(): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(DISTINCT m.id)')
            ->join('m.results', 'r')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The earliest recorded match, the starting point for a full-chain replay
     * (app:rating:replay), or null when the league has no matches.
     */
    public function findFirst(): ?MatchEntity
    {
        $matches = $this->createQueryBuilder('m')
            ->orderBy('m.timestamp', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return $matches[0] ?? null;
    }

    /**
     * The replay window: every match with results played at or after a point in
     * time, in the order the rating replay consumes it — chronological, ties
     * broken by recording order. Fun matches are included on purpose: the replay
     * is responsible for clearing their (stale) ratings after a type change.
     *
     * @return list<MatchEntity>
     */
    public function findPlayedFrom(DateTimeImmutable $from): array
    {
        return $this->createQueryBuilder('m')
            // fetch-join what the replay reads (avoid n+1 queries)
            ->addSelect('r', 't')
            ->join('m.results', 'r')
            ->join('r.team', 't')
            ->andWhere('m.timestamp >= :from')
            ->setParameter('from', $from)
            ->orderBy('m.timestamp', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
