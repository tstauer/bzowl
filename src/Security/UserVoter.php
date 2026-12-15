<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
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

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $currentUser = $token->getUser();
        $targetUser = $subject;

        if ($attribute === PermissionEnum::USER_VIEW->value) {
            if (!$this->hasPermission($currentUser, $attribute)) {
                $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

                return false;
            }

            return true;
        }

        // no-op, the check is there so the ID recognizes the type
        if (!$targetUser instanceof UserEntity) {
            return false;
        }

        // user changes require a logged-in user
        if (!$currentUser instanceof UserEntity) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        // Before the admin bypass: banning needs the permission itself, and
        // nobody bans themself.
        if ($attribute === PermissionEnum::USER_BAN->value) {
            if ($currentUser->id === $targetUser->id) {
                $vote?->addReason('Nobody can ban themself.');

                return false;
            }

            return $currentUser->hasPermission($attribute);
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

            $vote?->addReason('Users can only edit or delete their own account.');

            return false;
        }

        if (!$currentUser->hasPermission($attribute)) {
            $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

            return false;
        }

        return true;
    }
}
