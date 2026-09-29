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

    public function countActive(): int
    {
        return $this->count(['status' => UserStatusEnum::ACTIVE]);
    }
}
