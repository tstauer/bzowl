<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchParticipationEntity;
use App\Enum\MatchTypeEnum;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

class MatchParticipationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchParticipationEntity::class);
    }

    /**
     * The player's rating after their most recent rated participation —
     * optionally only counting matches played before a given point in time.
     * Null when the player has no rated participations (callers fall back to
     * the default rating). Mirrors MatchResultRepository::findLatestRatingForTeam(),
     * with two deliberate differences:
     * - fun matches are excluded explicitly via the type filter, never
     *   implicitly via their null ratings;
     * - official matches whose player rating could not be computed (a side
     *   without recorded participants) leave null ratings on their rows, so
     *   those rows are skipped too — the player's rating must come from their
     *   last participation that actually carried a rating.
     */
    public function findLatestRatingForUser(int $userId, ?DateTimeImmutable $before = null): ?int
    {
        $qb = $this->createQueryBuilder('p')
            ->select('p.newRating')
            ->join('p.matchResult', 'r')
            ->join('r.match', 'm')
            ->where('p.user = :user')
            ->andWhere('m.type = :ratedType')
            ->andWhere('p.newRating IS NOT NULL')
            ->setParameter('user', $userId)
            ->setParameter('ratedType', MatchTypeEnum::OFFICIAL->value)
            ->orderBy('m.timestamp', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults(1);

        if ($before !== null) {
            $qb->andWhere('m.timestamp < :before')
                ->setParameter('before', $before, Types::DATETIME_UTC_IMMUTABLE);
        }

        $rating = $qb->getQuery()->getOneOrNullResult(Query::HYDRATE_SINGLE_SCALAR);

        return $rating !== null ? (int) $rating : null;
    }
}
