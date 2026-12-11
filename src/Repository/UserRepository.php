<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserEntity::class);
    }

    /**
     * The player list: active players, oldest account first; paginated by
     * App\Service\ListPaginator. The team is fetched in the same query
     * (ManyToOne, so no fetchJoinCollection needed) — the list shows it for
     * every player.
     */
    public function createActiveListQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->leftJoin('u.team', 't')
            ->addSelect('t')
            ->where('u.status = :status')
            ->setParameter('status', UserStatusEnum::ACTIVE)
            ->orderBy('u.id', 'ASC');
    }

    /**
     * Players who can still log in and be addressed: the base of the pickers.
     */
    public function createActiveQueryBuilder(string $alias = 'u'): QueryBuilder
    {
        return $this->createQueryBuilder($alias)
            ->andWhere($alias . '.status = :activeStatus')
            ->setParameter('activeStatus', UserStatusEnum::ACTIVE);
    }

    /**
     * Active players by callsign, whatever its case (a game server reports the
     * callsign as typed), keyed by the lower-case name.
     *
     * @param list<string> $callsigns
     *
     * @return array<string, UserEntity>
     */
    public function findActiveByCallsigns(array $callsigns): array
    {
        if ($callsigns === []) {
            return [];
        }
        $users = $this->createActiveQueryBuilder()
            ->leftJoin('u.team', 't')
            ->addSelect('t')
            ->andWhere('LOWER(u.username) IN (:callsigns)')
            ->setParameter('callsigns', array_map(mb_strtolower(...), $callsigns))
            ->getQuery()
            ->getResult();
        $byName = [];
        foreach ($users as $user) {
            $byName[mb_strtolower($user->username)] = $user;
        }

        return $byName;
    }

    /** How many active players are on no team: the new captain of a reactivated team is one. */
    public function countActiveTeamless(): int
    {
        return (int) $this->createActiveQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.team IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Players a message can go to: active, and not the sender (a message to
     * oneself would reach nobody, the sender only keeps the Sent copy).
     */
    public function createRecipientQueryBuilder(?UserEntity $sender, string $alias = 'u'): QueryBuilder
    {
        $queryBuilder = $this->createActiveQueryBuilder($alias);
        if ($sender !== null) {
            $queryBuilder->andWhere($alias . ' != :sender')->setParameter('sender', $sender);
        }

        return $queryBuilder;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<UserEntity>
     */
    public function findRecipientsByIds(array $ids, ?UserEntity $sender): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->createRecipientQueryBuilder($sender)
            ->andWhere('u.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    public function countActive(): int
    {
        return $this->count(['status' => UserStatusEnum::ACTIVE]);
    }
}
