<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Stamps lastModifiedBy/lastModifiedAt when a person changes a match after it
 * was entered, so the match page can say "Last modified by".
 *
 * Lives at the Doctrine layer on purpose: the invariant "every modification is
 * audited" must hold for every writing path (GUI today, API tomorrow), not only
 * for controllers that remember to call a helper.
 *
 * Rules:
 * - Entering a match is not a modification: a new match, with its results and
 *   players, keeps both fields empty. createdBy/createdAt say who entered it.
 * - A change to the match, a result, or a player row stamps the match with the
 *   current user. Results and player rows only dirty their own row, not the
 *   MatchEntity, so they stamp their parent match.
 * - The rating replay is not a modification: when a correction moves the ratings
 *   of every later match, rows whose only changes are oldRating/newRating leave
 *   their match alone. Nobody changed those matches.
 * - Without user context (CLI fixtures, future API): nothing is stamped.
 * - A match being deleted is never stamped.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class MatchEntityListener
{
    /** Fields the rating replay rewrites on result and player rows. */
    private const array RATING_FIELDS = ['oldRating', 'newRating'];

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
        /** @var array<int, true> $notToStamp new matches and matches being deleted */
        $notToStamp = [];

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof MatchEntity) {
                $notToStamp[spl_object_id($entity)] = true;
            } elseif (($match = $this->parentMatch($entity)) !== null) {
                $matchesToStamp[spl_object_id($match)] = $match;
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof MatchEntity) {
                $matchesToStamp[spl_object_id($entity)] = $entity;
            } elseif (($match = $this->parentMatch($entity)) !== null && !$this->onlyRatingsChanged($uow->getEntityChangeSet($entity))) {
                $matchesToStamp[spl_object_id($match)] = $match;
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof MatchEntity) {
                $notToStamp[spl_object_id($entity)] = true;
            } elseif (($match = $this->parentMatch($entity)) !== null) {
                // Orphaned participation rows keep their back-reference so this stamp works.
                $matchesToStamp[spl_object_id($match)] = $match;
            }
        }

        $metadata = $em->getClassMetadata(MatchEntity::class);
        $now = new DateTimeImmutable();

        foreach (array_diff_key($matchesToStamp, $notToStamp) as $match) {
            $match->setLastModifiedBy($user);
            $match->setLastModifiedAt($now);
            $uow->recomputeSingleEntityChangeSet($metadata, $match);
        }
    }

    /**
     * The match a result or player row belongs to, or null for any other entity.
     */
    private function parentMatch(object $entity): ?MatchEntity
    {
        return match (true) {
            $entity instanceof MatchResultEntity => $entity->match,
            $entity instanceof MatchParticipationEntity => $entity->matchResult?->match,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $changeSet
     */
    private function onlyRatingsChanged(array $changeSet): bool
    {
        return array_diff(array_keys($changeSet), self::RATING_FIELDS) === [];
    }
}
