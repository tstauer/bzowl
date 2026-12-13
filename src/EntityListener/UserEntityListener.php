<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Deletes the e-mail address of an account that is disabled or deleted: its
 * player cannot log in to turn e-mails off, and gets none any more
 * (docs/domain/messaging.md). Here, so it holds for every way to do it.
 */
#[AsEntityListener(event: Events::postUpdate, entity: UserEntity::class)]
final readonly class UserEntityListener
{
    public function postUpdate(UserEntity $user, PostUpdateEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $changes = $entityManager->getUnitOfWork()->getEntityChangeSet($user);
        if (!isset($changes['status']) || $user->status === UserStatusEnum::ACTIVE) {
            return;
        }

        $entityManager->createQuery('DELETE FROM ' . UserEmailEntity::class . ' e WHERE e.user = :user')
            ->execute(['user' => $user]);
    }
}
