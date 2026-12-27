<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\RecordingViewData;
use App\Entity\MatchEntity;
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
     * Asks the database directly, so it also answers after a failed flush has
     * closed the entity manager.
     */
    public function isStored(string $reportId): bool
    {
        $metadata = $this->getClassMetadata();

        return $this->getEntityManager()->getConnection()->fetchOne(
            sprintf('SELECT 1 FROM %s WHERE %s = ?', $metadata->getTableName(), $metadata->getColumnName('reportId')),
            [$reportId],
        ) !== false;
    }

    /**
     * The match's recording, with the server that sent the report: the file is
     * there, also when a referee corrected the server of the match. For the match
     * page only, and nothing else of the receipt: it holds the sender's address.
     */
    public function recordingOf(MatchEntity $match): ?RecordingViewData
    {
        $recording = $this->createQueryBuilder('r')
            ->select('r.recording AS file', 's.name AS server')
            ->leftJoin('r.server', 's')
            ->where('r.match = :match')
            ->andWhere('r.recording IS NOT NULL')
            ->setParameter('match', $match)
            ->getQuery()
            ->getOneOrNullResult();

        return $recording === null ? null : new RecordingViewData($recording['file'], $recording['server']);
    }
}
