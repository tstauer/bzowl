<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchReportEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MatchReportEntity>
 */
class MatchReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchReportEntity::class);
    }

    /**
     * Is there a receipt for this report? Asks the database directly, so it
     * also answers after a failed flush has closed the entity manager.
     */
    public function isStored(string $reportId): bool
    {
        $metadata = $this->getClassMetadata();

        return $this->getEntityManager()->getConnection()->fetchOne(
            sprintf('SELECT 1 FROM %s WHERE %s = ?', $metadata->getTableName(), $metadata->getColumnName('reportId')),
            [$reportId],
        ) !== false;
    }
}
