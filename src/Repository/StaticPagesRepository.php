<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StaticPagesEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StaticPagesEntity>
 */
class StaticPagesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StaticPagesEntity::class);
    }

    /** In any case, as MySQL compares: "/rules/" is "/Rules/". */
    public function findByAddress(string $address): ?StaticPagesEntity
    {
        return $this->createQueryBuilder('p')
            ->where('LOWER(p.page) = :page')
            ->setParameter('page', mb_strtolower($address))
            ->orderBy('p.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Every page of bzowl_cms_paths (its title), and every address with a text
     * (no title), in one query and without the texts: each page of the website
     * asks for its footer.
     *
     * @return list<array{address: string, title: string|null}>
     */
    public function findPagesAndTexts(): array
    {
        return $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT request_path AS address, title FROM bzowl_cms_paths WHERE addon = 'staticPageEditor'
            UNION ALL
            SELECT page AS address, NULL AS title FROM bzowl_static_pages WHERE content <> ''",
        );
    }
}
