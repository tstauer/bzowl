<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MessageRecipientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MessageRecipientEntity::class);
    }

    public function findByUserAndFolderOrderedByMessageId(
        UserEntity $user,
        MessageFolderEnum $folder
    ) {
        $qb = $this->createQueryBuilder('mr');
        $qb->innerJoin('mr.message', 'm');
        $qb->addSelect('m');

        $qb->where('mr.user = :user');
        $qb->setParameter('user', $user);

        $qb->andWhere('mr.folder = :folder');
        $qb->setParameter('folder', $folder);

        $qb->andWhere('mr.isDeleted = false');

        $qb->orderBy('m.id', 'DESC');

        return $qb->getQuery()->getResult();
    }
}
