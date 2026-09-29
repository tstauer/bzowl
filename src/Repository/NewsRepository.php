<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NewsEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class NewsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NewsEntity::class);
    }

    /**
     * The news list of one legacy news page (the `page` column, e.g. "news"),
     * newest first; paginated by App\Service\ListPaginator. The author is
     * fetched in the same query (ManyToOne, so no fetchJoinCollection needed)
     * — every entry shows its author name.
     */
    public function createLatestListQueryBuilder(string $newsPage): QueryBuilder
    {
        return $this->createQueryBuilder('n')
            ->leftJoin('n.author', 'a')
            ->addSelect('a')
            ->where('n.page = :newsPage')
            ->setParameter('newsPage', $newsPage)
            ->orderBy('n.createdAt', 'DESC')
            ->addOrderBy('n.id', 'DESC');
    }
}
