<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NewsEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class NewsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NewsEntity::class);
    }

    /**
     * @return NewsEntity[]
     */
    public function findLatestByPage(string $page): array
    {
        return $this->findBy(['page' => $page], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
