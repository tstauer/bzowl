<?php

namespace App\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class TeamVoter extends Voter
{
    use AnonVoterTrait;
    use AdminVoterTrait;

    public function __construct(protected array $anonPermissions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof TeamEntity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if ($attribute === PermissionEnum::TEAM_VIEW->value) {
            return $this->hasPermission($user, $attribute);
        }

        // team changes require a logged-in user
        if (!$user instanceof UserEntity) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_CREATE->value => $this->canCreate($user, $attribute),
            PermissionEnum::TEAM_EDIT->value,
            PermissionEnum::TEAM_DELETE->value,
            PermissionEnum::TEAM_DEACTIVATE->value => $this->canManage($user, $subject, $attribute),
            default => $user->hasPermission($attribute),
        };
    }

    private function isTeamOwner(UserEntity $user, TeamEntity $team): bool
    {
        if (!$team->owner) {
            return false;
        }

        return $user->id === $team->owner->id;
    }

    private function canCreate(UserEntity $user, string $attribute): bool
    {
        // cannot create a team while being in a team
        if ($user->team) {
            return false;
        }

        return $user->hasPermission($attribute);
    }

    private function canManage(UserEntity $user, TeamEntity $team, string $attribute): bool
    {
        // team owners can delete or deactivate their team by default
        if ($this->isTeamOwner($user, $team)) {
            return true;
        }

        return $user->hasPermission($attribute);
    }
}
