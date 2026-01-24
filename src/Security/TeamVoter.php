<?php

namespace App\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class TeamVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        // We don't check for the team permissions in PermissionEnum as the PermissionVoter will take care of that.
        return $subject instanceof TeamEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        $team = $subject;

        // this voter only votes for team permissions
        if (!$team instanceof TeamEntity) {
            return false;
        }

        // team operations are only allowed for logged-in users
        if (!$user instanceof UserEntity) {
            return false;
        }

        // admins can do anything
        if ($user->hasRole(PermissionEnum::ROLE_ADMIN->value)) {
            return true;
        }

        // cannot create a team while being in a team
        if ($user->team && $attribute === PermissionEnum::TEAM_CREATE->value) {
            return false;
        }

        // team owners can delete or deactivate their team by default
        if ($user === $team->owner && in_array($attribute, [
            PermissionEnum::TEAM_EDIT->value,
            PermissionEnum::TEAM_DELETE->value,
            PermissionEnum::TEAM_DEACTIVATE->value,
        ], true)) {
            return true;
        }

        return $user->hasPermission($attribute);
    }
}
