<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MessageRepository extends ServiceEntityRepository
{
    /** Keeps the memory of an upkeep run small, however much has piled up. */
    private const int ORPHANS_PER_ROUND = 200;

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
     * Deletes for good the messages nobody holds a copy of any more, with
     * their copies. The upkeep run calls it (MaintenanceCommand).
     *
     * A message that a remaining one answers stays: the chain of answers tells
     * which conversation a message belongs to (findConversations()). So a
     * conversation nobody holds goes from its last answer backwards, one
     * round per answer.
     *
     * @return int how many messages were deleted
     */
    public function deleteOrphanedMessages(): int
    {
        $entityManager = $this->getEntityManager();
        $deleted = 0;

        do {
            /** @var list<MessageEntity> $orphans */
            $orphans = $this->createQueryBuilder('m')
                ->where(sprintf(
                    'NOT EXISTS (SELECT held.id FROM %s held WHERE held.message = m AND held.isDeleted = false)',
                    MessageRecipientEntity::class,
                ))
                ->andWhere(sprintf('NOT EXISTS (SELECT answer.id FROM %s answer WHERE answer.parent = m)', MessageEntity::class))
                ->setMaxResults(self::ORPHANS_PER_ROUND)
                ->getQuery()
                ->getResult();

            // Through the entity manager, so each message takes its copies along.
            foreach ($orphans as $orphan) {
                $entityManager->remove($orphan);
            }
            $entityManager->flush();
            $deleted += count($orphans);
        } while ($orphans !== []);

        return $deleted;
    }
}
