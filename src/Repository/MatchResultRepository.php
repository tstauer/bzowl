<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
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
        $qb->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE);

        return $qb->getQuery()->getResult();
    }

    /**
     * The team's rating after its most recent official match — optionally only
     * counting matches played before a given point in time. Null when the team
     * has no rated matches (callers fall back to the default rating). Fun
     * matches are excluded explicitly, never implicitly via their null ratings.
     * An official match that was not rated (it had more than two teams) is
     * skipped: the team stands where its last rated match left it.
     */
    public function findLatestRatingForTeam(int $teamId, ?DateTimeImmutable $before = null): ?int
    {
        $qb = $this->createQueryBuilder('r')
            ->select('r.newRating')
            ->join('r.match', 'm')
            ->where('r.team = :team')
            ->andWhere('m.type = :ratedType')
            ->andWhere('r.newRating IS NOT NULL')
            ->setParameter('team', $teamId)
            ->setParameter('ratedType', MatchTypeEnum::OFFICIAL->value)
            ->orderBy('m.timestamp', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults(1);

        if ($before !== null) {
            $qb->andWhere('m.timestamp < :before')
                ->setParameter('before', $before, Types::DATETIME_UTC_IMMUTABLE);
        }

        $rating = $qb->getQuery()->getOneOrNullResult(Query::HYDRATE_SINGLE_SCALAR);

        return $rating !== null ? (int) $rating : null;
    }

    /**
     * When each team last played, any match type: whether it is active (and
     * ranked) depends on it (ActivityScore::isCurrent).
     *
     * @return array<int, DateTimeImmutable> team id => time of its latest match
     */
    public function findLastMatchTimesPerTeam(): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.team) AS teamId', 'MAX(m.timestamp) AS lastAt')
            ->join('r.match', 'm')
            ->groupBy('r.team')
            ->getQuery()
            ->getArrayResult();

        $times = [];
        foreach ($rows as $row) {
            if ($row['teamId'] !== null) {
                $times[(int) $row['teamId']] = new DateTimeImmutable((string) $row['lastAt'], new DateTimeZone('UTC'));
            }
        }

        return $times;
    }

    /**
     * Latest rating per team in a single query: team ID => newRating of the team's
     * most recent official match. Teams without rated matches are absent (callers
     * fall back to the default rating). Feeds the score column on the team pages.
     * Fun matches are filtered in the correlated subquery as well, so a recent
     * fun match cannot shadow the team's last rated rating. The same goes for
     * an official match that was not rated, in both places.
     *
     * With $before, only matches played before that moment count: a past season
     * shows the rating each team had when the season ended.
     *
     * @return array<int, int>
     */
    public function findLatestRatingsPerTeam(?DateTimeImmutable $before = null): array
    {
        $beforeCondition = $before !== null ? 'AND m2.timestamp < :before' : '';
        $queryBuilder = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.team) AS teamId', 'r.newRating', 'r.id AS resultId')
            ->join('r.match', 'm')
            ->where('m.type = :ratedType')
            ->andWhere('r.newRating IS NOT NULL')
            ->andWhere(sprintf('m.timestamp = (
                SELECT MAX(m2.timestamp)
                FROM App\Entity\MatchResultEntity r2
                JOIN r2.match m2
                WHERE IDENTITY(r2.team) = IDENTITY(r.team)
                AND m2.type = :ratedType
                AND r2.newRating IS NOT NULL
                %s
            )', $beforeCondition))
            ->setParameter('ratedType', MatchTypeEnum::OFFICIAL->value);

        if ($before !== null) {
            $queryBuilder->setParameter('before', $before, Types::DATETIME_UTC_IMMUTABLE);
        }

        $rows = $queryBuilder->getQuery()->getResult();

        $ratings = [];
        foreach ($rows as $row) {
            $teamId = (int) $row['teamId'];
            // Two matches can share a timestamp; the later-recorded result wins.
            if (!isset($ratings[$teamId]) || $row['resultId'] > $ratings[$teamId]['resultId']) {
                $ratings[$teamId] = ['resultId' => $row['resultId'], 'newRating' => (int) $row['newRating']];
            }
        }

        return array_map(static fn(array $row): int => $row['newRating'], $ratings);
    }

    /**
     * The scores of every official match played from $from up to, but not
     * including, $until, in the order they were played. Only scalars are
     * loaded, so a whole season stays cheap to read.
     *
     * @return array<int, array<int, int>> match id => (team id => score)
     */
    public function findOfficialScoresBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('m.id AS matchId', 'IDENTITY(r.team) AS teamId', 'r.score')
            ->join('r.match', 'm')
            ->where('m.type = :officialType')
            ->andWhere('m.timestamp >= :from')
            ->andWhere('m.timestamp < :until')
            ->setParameter('officialType', MatchTypeEnum::OFFICIAL->value)
            ->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('m.timestamp', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $scores = [];
        foreach ($rows as $row) {
            $scores[(int) $row['matchId']][(int) $row['teamId']] = (int) $row['score'];
        }

        return $scores;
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

    public function countTeamMatches(int $teamId): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(DISTINCT r.match)')
            ->where('r.team = :team')
            ->setParameter('team', $teamId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Every result of one team, in played order (kickoff, then recording
     * order), for the home page's "Your team" and the team page. Each
     * result's match comes with all of its results and their teams, and with
     * who entered it, in the same query, so the opponents, the team count,
     * and the entry are read without one query per match.
     *
     * @return list<MatchResultEntity>
     */
    public function findTeamHistory(int $teamId): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('m', 'mr', 'mt', 'cb')
            ->join('r.match', 'm')
            ->join('m.results', 'mr')
            ->join('mr.team', 'mt')
            ->join('m.createdBy', 'cb')
            ->where('r.team = :team')
            ->setParameter('team', $teamId)
            ->orderBy('m.timestamp', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->addOrderBy('mr.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
