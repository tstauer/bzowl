<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\TeamInvitationRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class TeamVoter extends Voter
{
    use AnonVoterTrait;
    use AdminVoterTrait;

    public function __construct(
        protected array $anonPermissions,
        private readonly TeamInvitationRepository $teamInvitationRepository
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!$subject instanceof TeamEntity) {
            return false;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_VIEW->value,
            PermissionEnum::TEAM_CREATE->value,
            PermissionEnum::TEAM_CAPTAIN_EDIT->value,
            PermissionEnum::TEAM_JOIN->value,
            PermissionEnum::TEAM_LEAVE->value,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value,
            PermissionEnum::TEAM_REACTIVATE->value,
            PermissionEnum::TEAM_INVITE_CREATE->value,
            PermissionEnum::TEAM_INVITATION_VIEW->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value,
            PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value => true,
            default => false,
        };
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

        // team leaving requires a user not to be captain
        if ($attribute === PermissionEnum::TEAM_LEAVE->value) {
            return $this->canLeave($user, $subject);
        }

        if ($attribute === PermissionEnum::TEAM_JOIN->value) {
            return $this->canJoin($user, $subject);
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_CREATE->value => $this->canCreate($user, $attribute),
            PermissionEnum::TEAM_CAPTAIN_EDIT->value,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value => $this->canManage($user, $subject, $attribute),
            PermissionEnum::TEAM_INVITE_CREATE->value,
            PermissionEnum::TEAM_INVITATION_VIEW->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value => $this->canInvite($user, $subject, $attribute),
            PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value => $this->canRemoveMember($user, $subject),
            PermissionEnum::TEAM_REACTIVATE->value => false, # only admins can reactivate teams
            default => false,
        };
    }

    private function canCreate(UserEntity $user, string $attribute): bool
    {
        // cannot create a team while being in a team
        if ($user->team) {
            return false;
        }

        return $user->hasPermission($attribute);
    }

    private function canJoin(UserEntity $user, TeamEntity $team): bool
    {
        if ($user->isMember($team)) {
            return false;
        }

        if ($team->isDeactivated) {
            return false;
        }

        if ($user->team) {
            return false;
        }

        if ($team->isPubliclyJoinable) {
            return $this->hasPermission($user, PermissionEnum::TEAM_JOIN->value);
        }

        if ($this->teamInvitationRepository->hasPendingInvitation($team, $user)) {
            return $this->hasPermission($user, PermissionEnum::TEAM_JOIN->value);
        }

        return false;
    }

    private function canLeave(UserEntity $user, TeamEntity $team): bool
    {
        if ($team->isDeactivated) {
            return false;
        }

        if (!$user->isMember($team)) {
            return false;
        }

        if ($user->isTeamOwner($team)) {
            return false;
        }

        return true;
    }

    private function canRemoveMember(UserEntity $user, TeamEntity $team): bool
    {
        if ($team->isDeactivated) {
            return false;
        }

        // only the captain manages the roster, a permission alone is not enough
        return $user->isTeamOwner($team);
    }

    private function canInvite(UserEntity $user, TeamEntity $team, string $attribute): bool
    {
        if ($user->isTeamOwner($team)) {
            return true;
        }

        if (!$user->isMember($team)) {
            return false;
        }

        // team members can view invitations by default
        if ($attribute === PermissionEnum::TEAM_INVITATION_VIEW->value) {
            return true;
        }

        return $user->hasPermission($attribute);
    }


    private function canManage(UserEntity $user, TeamEntity $team, string $attribute): bool
    {
        $anyTeamPermission = match ($attribute) {
            PermissionEnum::TEAM_CAPTAIN_EDIT->value => PermissionEnum::TEAM_ANY_EDIT,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value => PermissionEnum::TEAM_ANY_DEACTIVATE,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value => PermissionEnum::TEAM_ANY_DELETE,
        };

        if ($user->hasPermission($anyTeamPermission->value)) {
            return true;
        }

        return $user->isTeamOwner($team) && $user->hasPermission($attribute);
    }
}
