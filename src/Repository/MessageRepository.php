<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MessageEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MessageEntity::class);
    }

    /**
     * The newest notice the website sent to this one player in the sender's
     * name since $since. The website's own notices carry no one-time key;
     * every message a person writes does (MessageEntity::$submissionKey).
     */
    public function findLatestNoticeTo(UserEntity $sender, UserEntity $recipient, DateTimeImmutable $since): ?MessageEntity
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.addressedUsers', 'u')
            ->where('m.sender = :sender')
            ->andWhere('u = :recipient')
            ->andWhere('m.submissionKey IS NULL')
            ->andWhere('m.sentAt >= :since')
            ->setParameter('sender', $sender)
            ->setParameter('recipient', $recipient)
            ->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('m.sentAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The first message of the conversation each message belongs to, also
     * across messages a player has no copy of. One query per round of answers
     * that is not known yet.
     *
     * @param list<int> $messageIds
     *
     * @return array<int, int> message id => id of the first message
     */
    public function findConversations(array $messageIds): array
    {
        $parents = [];
        $unknown = array_unique($messageIds);
        while ($unknown !== []) {
            $rows = $this->createQueryBuilder('m')
                ->select('m.id', 'IDENTITY(m.parent) AS parent')
                ->where('m.id IN (:ids)')
                ->setParameter('ids', $unknown)
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as ['id' => $id, 'parent' => $parent]) {
                $parents[$id] = $parent === null ? null : (int) $parent;
            }
            $unknown = array_values(array_diff(array_unique(array_filter($parents)), array_keys($parents)));
        }

        $conversations = [];
        foreach ($messageIds as $id) {
            $first = $id;
            while (isset($parents[$first])) {
                $first = $parents[$first];
            }
            $conversations[$id] = $first;
        }

        return $conversations;
    }

    /**
     * Finds and deletes messages that are marked as deleted by ALL recipients.
     * Returns the number of deleted messages.
     */
    public function deleteOrphanedMessages(): int
    {
        $qb = $this->createQueryBuilder('m');

        // We want messages where...
        // ALL related recipient entries have isDeleted = true
        // OR there are NO recipient entries at all (zombies)

        // Subquery: Count active (not deleted) recipients for a message
        $subQuery = $this->createQueryBuilder('mr')
            ->select('COUNT(mr.id)')
            ->from(\App\Entity\MessageRecipientEntity::class, 'mr')
            ->where('mr.message = m.id')
            ->andWhere('mr.isDeleted = :false'); // Assuming you want to keep it if ANYONE still has it

        $candidates = $qb
            ->where(sprintf('(%s) = 0', $subQuery->getDQL()))
            ->setParameter('false', false)
            ->getQuery()
            ->getResult();

        $count = 0;
        foreach ($candidates as $message) {
            $this->_em->remove($message);
            $count++;
        }

        $this->_em->flush();

        return $count;
    }
}
