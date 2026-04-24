<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class UserVoter extends Voter
{
    use AnonVoterTrait;
    use AdminVoterTrait;

    public function __construct(protected array $anonPermissions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof UserEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $currentUser = $token->getUser();
        $targetUser = $subject;

        if ($attribute === PermissionEnum::USER_VIEW->value) {
            return $this->hasPermission($currentUser, $attribute);
        }

        // no-op, the check is there so the ID recognizes the type
        if (!$targetUser instanceof UserEntity) {
            return false;
        }

        // user changes require a logged-in user
        if (!$currentUser instanceof UserEntity) {
            return false;
        }

        if ($this->isAdmin($currentUser)) {
            return true;
        }

        // the user can edit and delete their own account
        if ($currentUser->id !== $targetUser->id &&
            in_array($attribute, [
                PermissionEnum::USER_EDIT->value,
                PermissionEnum::USER_DELETE->value,
            ], true)) {

            return false;
        }

        return $currentUser->hasPermission($attribute);
    }
}
