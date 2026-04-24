<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\UserEntity;
use Symfony\Component\Security\Core\User\UserInterface;

trait AnonVoterTrait
{
    private function hasPermission(?UserInterface $userEntity, string $attribute): bool
    {
        // only apply anon permissions to not logged-in users
        if (!$userEntity instanceof UserEntity) {
            return in_array($attribute, $this->anonPermissions, true);
        }

        return $userEntity->hasPermission($attribute);
    }
}
