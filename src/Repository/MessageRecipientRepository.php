<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MessageRecipientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MessageRecipientEntity::class);
    }

    public function findByUserAndFolderNewestFirst(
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

        // The list shows each message's date, so it goes by that date; the
        // same date goes by the later stored one first.
        $qb->orderBy('m.sentAt', 'DESC');
        $qb->addOrderBy('m.id', 'DESC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Unread messages in the user's inbox, as shown on the Inbox folder badge.
     */
    public function countUnreadInbox(UserEntity $user): int
    {
        return (int) $this->createQueryBuilder('mr')
            ->select('COUNT(mr.id)')
            ->where('mr.user = :user')
            ->andWhere('mr.folder = :folder')
            ->andWhere('mr.status = :status')
            ->andWhere('mr.isDeleted = false')
            ->setParameter('user', $user)
            ->setParameter('folder', MessageFolderEnum::INBOX)
            ->setParameter('status', MessageStatusEnum::UNREAD)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
