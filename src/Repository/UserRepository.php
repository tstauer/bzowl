<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserEntity::class);
    }

    public function findAllActive(): array
    {
        return $this->findBy([
            'status' => UserStatusEnum::ACTIVE,
        ], ['id' => 'ASC']);
    }
}
