<?php

namespace App\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class UserVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof UserEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $currentUser = $token->getUser();
        $targetUser = $subject;

        // this voter only votes for team permissions
        if (!$targetUser instanceof UserEntity) {
            return false;
        }

        // user operations are only allowed for logged-in users
        if (!$currentUser instanceof UserEntity) {
            return false;
        }

        // admins can do anything
        if ($currentUser->hasRole(PermissionEnum::ROLE_ADMIN->value)) {
            return true;
        }

        // the user can edit and delete their own account
        if ($currentUser !== $targetUser &&
            in_array($attribute, [
                PermissionEnum::USER_EDIT->value,
                PermissionEnum::USER_DELETE->value,
            ], true)) {

            return false;
        }

        return $currentUser->hasPermission($attribute);
    }
}
