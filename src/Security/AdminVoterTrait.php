<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\User\UserInterface;

trait AdminVoterTrait
{
    public function isAdmin(?UserInterface $user): bool
    {
        if (!$user instanceof UserEntity) {
            return false;
        }

        return $user->hasRole(PermissionEnum::ROLE_ADMIN->value);
    }
}
