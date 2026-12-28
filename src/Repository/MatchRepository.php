<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class MatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MatchEntity::class);
    }

    /**
     * The match list, newest first; paginated by App\Service\ListPaginator
     * (with fetchJoinCollection: the results are a to-many join). Ties on the
     * kickoff time fall back to the recording order, so page boundaries are
     * stable. Matches without results are not listed.
     */
    public function createListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            // fetch-join everything the list view data reads (avoid n+1 queries)
            ->addSelect('r', 't', 'p', 'u', 'c', 'e')
            ->join('m.results', 'r')
            // left: a side without a league team belongs to the match, too
            ->leftJoin('r.team', 't')
            ->leftJoin('r.participations', 'p')
            ->leftJoin('p.user', 'u')
            ->join('m.createdBy', 'c')
            ->leftJoin('m.lastModifiedBy', 'e')
            ->orderBy('m.timestamp', 'DESC')
            ->addOrderBy('m.id', 'DESC');
    }

    /**
     * The maps played so far. Two spellings of one name may both be here:
     * whether they are the same depends on the database.
     *
     * @return list<string>
     */
    public function findMaps(): array
    {
        return $this->createQueryBuilder('m')
            ->select('DISTINCT m.map')
            ->where('m.map IS NOT NULL')
            ->orderBy('m.map')
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * How many matches each map has, by its written name. As above, databases
     * differ in which names are the same.
     *
     * @return list<array{map: string, matches: int}>
     */
    public function countByMap(): array
    {
        return $this->createQueryBuilder('m')
            ->select('m.map AS map', 'COUNT(m.id) AS matches')
            ->where('m.map IS NOT NULL')
            ->groupBy('m.map')
            ->orderBy('m.map')
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * The match list narrowed by a search (App\Dto\MatchSearch), newest first,
     * with the list's fetch-joins: every result of each match stays. With a
     * second set of teams, a match counts only when one team of each set took
     * part, two different teams, so a team that fits both texts does not
     * meet itself.
     *
     * @param list<int>|null $teams   null: any team
     * @param list<int>|null $against null: no second team asked for
     * @param non-empty-list<string>|null $maps every name of the map asked for; null: any map
     */
    public function createSearchQueryBuilder(?array $teams, ?array $against, ?array $maps, ?DateTimeImmutable $from, ?DateTimeImmutable $until): QueryBuilder
    {
        $queryBuilder = $this->createListQueryBuilder();
        if ($teams !== null) {
            $found = $this->getEntityManager()->createQueryBuilder()
                ->select('IDENTITY(s1.match)')
                ->from(MatchResultEntity::class, 's1')
                ->where('s1.team IN (:teams)');
            if ($against !== null) {
                $found->join(MatchResultEntity::class, 's2', 'WITH', 's2.match = s1.match AND s2.team <> s1.team AND s2.team IN (:against)');
                // No team has the id 0: nothing found stays nothing found.
                $queryBuilder->setParameter('against', $against ?: [0]);
            }
            $queryBuilder->andWhere($queryBuilder->expr()->in('m.id', $found->getDQL()))->setParameter('teams', $teams ?: [0]);
        }
        if ($maps !== null) {
            $queryBuilder->andWhere('m.map IN (:maps)')->setParameter('maps', $maps);
        }
        if ($from !== null) {
            $queryBuilder->andWhere('m.timestamp >= :from')->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE);
        }
        if ($until !== null) {
            $queryBuilder->andWhere('m.timestamp < :until')->setParameter('until', $until, Types::DATETIME_UTC_IMMUTABLE);
        }

        return $queryBuilder;
    }

    /**
     * The years from the newest match to the oldest, for the search's "When".
     *
     * @return list<int>
     */
    public function findYears(): array
    {
        [$oldest, $newest] = array_values($this->createQueryBuilder('m')
            ->select('MIN(m.timestamp) AS oldest', 'MAX(m.timestamp) AS newest')
            ->getQuery()
            ->getSingleResult());
        if ($oldest === null || $newest === null) {
            return [];
        }

        return range((int) substr((string) $newest, 0, 4), (int) substr((string) $oldest, 0, 4));
    }

    /**
     * Below a match: the other matches in which at least two of its teams
     * played, any further teams included, newest first. With two teams these
     * are the matches between them; with more, those between any two of them
     * (design/daylight README "Match page: three teams"). Only league teams
     * count: "Red" is somebody else in every match. Loaded with the list's
     * fetch-joins, every result of each match.
     *
     * @return list<MatchEntity>
     */
    public function findOtherMatchesBetween(MatchEntity $match, int $limit): array
    {
        $teams = [];
        foreach ($match->results as $result) {
            if ($result->team !== null) {
                $teams[] = $result->team;
            }
        }
        if (count($teams) < 2) {
            return [];
        }

        $ids = $this->createQueryBuilder('o')
            ->select('o.id')
            ->join('o.results', 'x')
            ->where('o != :match')
            ->andWhere('x.team IN (:teams)')
            ->groupBy('o.id, o.timestamp')
            ->having('COUNT(DISTINCT x.team) >= 2')
            ->orderBy('o.timestamp', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->setParameter('match', $match)
            ->setParameter('teams', $teams)
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();
        if ($ids === []) {
            return [];
        }

        return $this->createListQueryBuilder()
            ->where('m.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /**
     * The matches in the order they were entered, newest entry first (the
     * home page's "Latest results"): a match entered late shows up on top,
     * not buried at its kickoff time. Same fetch-joins as the list, so it is
     * paginated with fetchJoinCollection as well.
     */
    public function createEntryOrderQueryBuilder(): QueryBuilder
    {
        return $this->createListQueryBuilder()
            ->orderBy('m.id', 'DESC');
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
            ->addSelect('r', 't', 'p')
            ->join('m.results', 'r')
            // left: with one side missing, the match would count as unrated
            ->leftJoin('r.team', 't')
            ->leftJoin('r.participations', 'p')
            ->andWhere('m.timestamp >= :from')
            ->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('m.timestamp', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * How many matches of each type were played from $from up to, but not
     * including, $until. Every type is listed, with 0 where none was played.
     *
     * @return array<string, int> match type value => count
     */
    public function countByTypeBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('m.type AS type', 'COUNT(m.id) AS matchCount')
            ->andWhere('m.timestamp >= :from')
            ->andWhere('m.timestamp < :until')
            ->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIME_UTC_IMMUTABLE)
            ->groupBy('m.type')
            ->getQuery()
            ->getArrayResult();

        $counts = array_fill_keys(array_map(static fn(MatchTypeEnum $type): string => $type->value, MatchTypeEnum::cases()), 0);
        foreach ($rows as $row) {
            $counts[$row['type']->value] = (int) $row['matchCount'];
        }

        return $counts;
    }

    /**
     * The map of each match played from $from up to, but not including, $until;
     * matches without one are left out. Not counted here: a database takes
     * "HiX" and "hix" for one name and answers with either.
     *
     * @return list<array{map: string, type: MatchTypeEnum}>
     */
    public function findMapsBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('m')
            ->select('m.map', 'm.type')
            ->andWhere('m.map IS NOT NULL')
            ->andWhere('m.timestamp >= :from')
            ->andWhere('m.timestamp < :until')
            ->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIME_UTC_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();
    }
}
