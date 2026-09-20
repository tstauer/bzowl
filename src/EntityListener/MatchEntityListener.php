<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Stamps lastModifiedBy/lastModifiedAt whenever a match is created or changed.
 *
 * Lives at the Doctrine layer on purpose: the invariant "every modification is
 * audited" must hold for every write path (GUI today, API tomorrow), not only
 * for controllers that remember to call a helper.
 *
 * Rules:
 * - Update (always a manual GUI edit): overwrite both fields with the current user.
 * - Insert with user context (GUI create): fill both fields, unless they were set
 *   explicitly (fixtures seed historical editors).
 * - Without user context (CLI fixtures, future API): leave both fields untouched.
 *
 * Score, team or player changes only dirty the MatchResultEntity (or its participant
 * join table), not the MatchEntity itself -- those changes stamp the parent match too.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class MatchEntityListener
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof UserEntity) {
            return;
        }

        $em = $args->getObjectManager();
        assert($em instanceof EntityManagerInterface);
        $uow = $em->getUnitOfWork();

        /** @var array<int, MatchEntity> $matchesToStamp keyed by object id, so a match is stamped once per flush */
        $matchesToStamp = [];
        /** @var array<int, true> $newMatches */
        $newMatches = [];

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($entity)] = $entity;
                $newMatches[spl_object_id($entity)] = true;
            } elseif ($entity instanceof MatchResultEntity && $entity->match instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($entity->match)] = $entity->match;
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($entity)] = $entity;
            } elseif ($entity instanceof MatchResultEntity && $entity->match instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($entity->match)] = $entity->match;
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof MatchResultEntity && $entity->match instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($entity->match)] = $entity->match;
            }
        }

        // Player-only changes only dirty the participant join table, not the result entity.
        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            $owner = $collection->getOwner();
            if ($owner instanceof MatchResultEntity && $owner->match instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($owner->match)] = $owner->match;
            }
        }

        // Never stamp a match that is being deleted in the same flush.
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof MatchEntity) {
                unset($matchesToStamp[spl_object_id($entity)]);
            }
        }

        $metadata = $em->getClassMetadata(MatchEntity::class);
        $now = new DateTimeImmutable();

        foreach ($matchesToStamp as $oid => $match) {
            // Inserts keep explicitly seeded values (fixtures with historical editors).
            if (isset($newMatches[$oid]) && $match->getLastModifiedBy() !== null) {
                continue;
            }

            $match->setLastModifiedBy($user);
            $match->setLastModifiedAt($now);
            $uow->recomputeSingleEntityChangeSet($metadata, $match);
        }
    }
}
