<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Enum\UserStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class TeamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TeamEntity::class);
    }

    /**
     * Every team's name by its id, deactivated teams too: their matches stay
     * findable.
     *
     * @return array<int, string>
     */
    public function findNames(): array
    {
        return array_column(
            $this->createQueryBuilder('t')->select('t.id', 't.name')->getQuery()->getArrayResult(),
            'name',
            'id',
        );
    }

    public function findAllNotDeactivated(): array
    {
        // Alphabetical base order; TeamService re-sorts by the derived current
        // rating (the score column is no longer read from the team table).
        return $this->findBy(['isDeactivated' => false], ['name' => 'ASC']);
    }

    /**
     * How many members each team has, for the team list, in one query.
     *
     * @return array<int, int> team id => number of members; teams without members are absent
     */
    public function countMembersPerTeam(): array
    {
        return array_map(intval(...), array_column(
            $this->createQueryBuilder('t')
                ->select('t.id', 'COUNT(u.id) AS memberCount')
                ->join('t.members', 'u')
                ->groupBy('t.id')
                ->getQuery()
                ->getArrayResult(),
            'memberCount',
            'id',
        ));
    }

    /**
     * Teams a message can go to: not deactivated, and with at least one
     * member (a team without members would reach nobody).
     */
    public function createRecipientQueryBuilder(string $alias = 't'): QueryBuilder
    {
        return $this->createQueryBuilder($alias)
            ->andWhere($alias . '.isDeactivated = :deactivated')
            ->andWhere('SIZE(' . $alias . '.members) > 0')
            ->setParameter('deactivated', false);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<TeamEntity>
     */
    public function findRecipientsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->createRecipientQueryBuilder()
            ->andWhere('t.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /** @return list<TeamEntity> */
    public function findAllDeactivated(): array
    {
        return $this->findBy(['isDeactivated' => true], ['name' => 'ASC']);
    }

    public function countDeactivated(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.isDeactivated = :isDeactivated')
            ->setParameter('isDeactivated', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Every player of a team the game servers know by name, team by team. Plain
     * rows, no entities: each server asks for all of them every few minutes.
     *
     * @return list<array{teamId: int, teamName: string, bzid: string}>
     */
    public function findPlayersOfActiveTeams(): array
    {
        return $this->createQueryBuilder('t')
            ->select('t.id AS teamId', 't.name AS teamName', 'u.bzbbId AS bzid')
            ->join('t.members', 'u')
            ->andWhere('t.isDeactivated = false')
            ->andWhere('u.status = :active')
            ->andWhere('u.bzbbId IS NOT NULL')
            ->setParameter('active', UserStatusEnum::ACTIVE)
            ->orderBy('t.id')
            ->addOrderBy('u.id')
            ->getQuery()
            ->getArrayResult();
    }
}
