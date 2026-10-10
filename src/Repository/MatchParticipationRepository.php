<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchParticipationEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\UserStatusEnum;
use DateInterval;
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

    /**
     * One row per recorded participation, for the activity scores: who played,
     * in which kind of match, and for how long. Without bounds it covers the
     * whole history; with $userIds only those players. Deleted accounts are
     * left out; they are gone from the league.
     *
     * @param list<int>|null $userIds
     * @return list<array{userId: int, username: string, type: MatchTypeEnum, duration: DateInterval}>
     */
    public function findActivityRowsBetween(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $until = null,
        ?array $userIds = null,
    ): array {
        $queryBuilder = $this->createQueryBuilder('p')
            ->select('u.id AS userId', 'u.username', 'm.type', 'm.duration')
            ->join('p.user', 'u')
            ->join('p.matchResult', 'r')
            ->join('r.match', 'm')
            ->where('u.status != :deleted')
            ->setParameter('deleted', UserStatusEnum::DELETED)
            ->orderBy('m.timestamp', 'ASC')
            ->addOrderBy('m.id', 'ASC');

        if ($from !== null) {
            $queryBuilder->andWhere('m.timestamp >= :from')->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE);
        }
        if ($until !== null) {
            $queryBuilder->andWhere('m.timestamp < :until')->setParameter('until', $until, Types::DATETIME_UTC_IMMUTABLE);
        }
        if ($userIds !== null) {
            $queryBuilder->andWhere('u.id IN (:userIds)')->setParameter('userIds', $userIds);
        }

        return array_map(static fn(array $row): array => [
            'userId' => (int) $row['userId'],
            'username' => (string) $row['username'],
            'type' => $row['type'],
            'duration' => $row['duration'],
        ], $queryBuilder->getQuery()->getArrayResult());
    }

    /**
     * Every match the player was recorded in, of any type: the lifetime figure
     * on the profile.
     */
    public function countParticipations(int $userId): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.user = :user')
            ->setParameter('user', $userId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
