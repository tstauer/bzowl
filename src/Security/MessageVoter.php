<?php

namespace App\Security;

use App\Entity\MessageEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class MessageVoter extends Voter
{

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof MessageEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        // no anon messages allowed
        if (!$user instanceof UserEntity) {
            return false;
        }

        // admins can do anything
        if ($user->hasRole(PermissionEnum::ROLE_ADMIN->value)) {
            return true;
        }

        return $user->hasPermission($attribute);
    }
}
