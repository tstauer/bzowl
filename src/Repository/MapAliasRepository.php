<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MapAliasEntity;
use App\Service\MapRules;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MapAliasEntity>
 */
class MapAliasRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MapAliasEntity::class);
    }

    /** All of them: a league has few, and one can lead to the next. */
    public function rules(): MapRules
    {
        return MapRules::of(array_column(
            $this->createQueryBuilder('a')->select('a.alias', 'a.name')->getQuery()->getArrayResult(),
            'name',
            'alias',
        ));
    }
}
