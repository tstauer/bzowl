<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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

    /**
     * Unread inbox copies no e-mail told the player of, oldest first.
     *
     * @return list<MessageRecipientEntity>
     */
    public function findWaitingForEmail(UserEntity $user, DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('mr')
            ->innerJoin('mr.message', 'm')
            ->addSelect('m')
            ->where('mr.user = :user')
            ->andWhere('mr.folder = :folder')
            ->andWhere('mr.status = :status')
            ->andWhere('mr.isDeleted = false')
            ->andWhere('mr.emailedAt IS NULL')
            ->andWhere('m.sentAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('folder', MessageFolderEnum::INBOX)
            ->setParameter('status', MessageStatusEnum::UNREAD)
            ->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('m.sentAt', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * What an e-mail told the player of and they have not opened since.
     *
     * @return list<array{message: int, emailedAt: DateTimeImmutable}>
     */
    public function findEmailedUnopened(UserEntity $user, DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('mr')
            ->select('IDENTITY(mr.message) AS message', 'mr.emailedAt')
            ->where('mr.user = :user')
            ->andWhere('mr.status = :status')
            ->andWhere('mr.isDeleted = false')
            ->andWhere('mr.emailedAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('status', MessageStatusEnum::UNREAD)
            ->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Messages the player read, deleted, or wrote, from the one with this id on
     * or told of in an e-mail since then.
     *
     * @return list<array{message: int, emailedAt: ?DateTimeImmutable}>
     */
    public function findOpenedSince(UserEntity $user, int $messageId, DateTimeImmutable $emailedAt): array
    {
        return $this->createQueryBuilder('mr')
            ->select('IDENTITY(mr.message) AS message', 'mr.emailedAt')
            ->where('mr.user = :user')
            ->andWhere('mr.status = :status OR mr.isDeleted = true')
            ->andWhere('IDENTITY(mr.message) >= :message OR mr.emailedAt >= :emailedAt')
            ->setParameter('user', $user)
            ->setParameter('status', MessageStatusEnum::READ)
            ->setParameter('message', $messageId)
            ->setParameter('emailedAt', $emailedAt, Types::DATETIME_UTC_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();
    }
}
