<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Two requests with the same form at the same moment: both look for what an
 * earlier one stored before either has stored anything. This plays the other
 * request. Its row, with the same submission key, lands just as this request
 * saves its own entity, after the look, so only the database can stop the
 * second row.
 */
final class OtherRequestStoresFirst
{
    /** The other request's row, once stored. */
    public ?int $id = null;

    /**
     * @param class-string         $entityClass what this request is about to store
     * @param array<string, mixed> $row         the other request's row in $table, without its key
     */
    private function __construct(
        private readonly Connection $connection,
        private readonly string $entityClass,
        private readonly string $table,
        private readonly array $row,
    ) {
    }

    /**
     * @param class-string         $entityClass
     * @param array<string, mixed> $row
     */
    public static function before(EntityManagerInterface $entityManager, string $entityClass, string $table, array $row): self
    {
        $other = new self($entityManager->getConnection(), $entityClass, $table, $row);
        $entityManager->getEventManager()->addEventListener(Events::preFlush, $other);

        return $other;
    }

    public function preFlush(PreFlushEventArgs $args): void
    {
        if ($this->id !== null) {
            return;
        }

        foreach ($args->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof $this->entityClass) {
                $this->connection->insert($this->table, [...$this->row, 'submission_key' => $entity->submissionKey]);
                $this->id = (int) $this->connection->lastInsertId();

                return;
            }
        }
    }
}
