<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\StaticPageVersionViewData;
use App\Entity\StaticPageVersionEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Reads values, never entities: after a save the database refused, a loaded
 * author would mix with the viewer's own detached account and team.
 *
 * @extends ServiceEntityRepository<StaticPageVersionEntity>
 */
class StaticPageVersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StaticPageVersionEntity::class);
    }

    public function findLatest(string $address): ?StaticPageVersionViewData
    {
        return $this->createViewQueryBuilder()
            ->where('LOWER(v.page) = :page')
            ->setParameter('page', mb_strtolower($address))
            ->orderBy('v.number', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByNumber(string $address, int $number): ?StaticPageVersionViewData
    {
        return $this->createViewQueryBuilder()
            ->where('LOWER(v.page) = :page')
            ->andWhere('v.number = :number')
            ->setParameter('page', mb_strtolower($address))
            ->setParameter('number', $number)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<StaticPageVersionViewData> the latest version of every page that has one */
    public function findLatestOfEachPage(): array
    {
        return $this->createViewQueryBuilder()
            ->where('v.number = (SELECT MAX(w.number) FROM ' . StaticPageVersionEntity::class . ' w WHERE LOWER(w.page) = LOWER(v.page))')
            ->getQuery()
            ->getResult();
    }

    private function createViewQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('v')
            ->select(sprintf('NEW %s(v.page, v.number, v.rawContent, v.content, v.createdAt, a.username)', StaticPageVersionViewData::class))
            ->leftJoin('v.author', 'a');
    }
}
