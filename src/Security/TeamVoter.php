<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\TeamInvitationRepository;
use LogicException;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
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

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if ($attribute === PermissionEnum::TEAM_VIEW->value) {
            if (!$this->hasPermission($user, $attribute)) {
                $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

                return false;
            }

            return true;
        }

        // team changes require a logged-in user
        if (!$user instanceof UserEntity) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        // team leaving requires a user not to be captain
        if ($attribute === PermissionEnum::TEAM_LEAVE->value) {
            return $this->canLeave($user, $subject, $vote);
        }

        if ($attribute === PermissionEnum::TEAM_JOIN->value) {
            return $this->canJoin($user, $subject, $vote);
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        // only admins can reactivate teams
        if ($attribute === PermissionEnum::TEAM_REACTIVATE->value) {
            $vote?->addReason('Only admins can reactivate teams.');

            return false;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_CREATE->value => $this->canCreate($user, $attribute, $vote),
            PermissionEnum::TEAM_CAPTAIN_EDIT->value,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value => $this->canManage($user, $subject, $attribute, $vote),
            PermissionEnum::TEAM_INVITE_CREATE->value,
            PermissionEnum::TEAM_INVITATION_VIEW->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value => $this->canInvite($user, $subject, $attribute, $vote),
            PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value => $this->canRemoveMember($user, $subject, $vote),
            default => false,
        };
    }

    private function canCreate(UserEntity $user, string $attribute, ?Vote $vote): bool
    {
        // cannot create a team while being in a team
        if ($user->team) {
            $vote?->addReason('The user cannot create a team while belonging to another team.');

            return false;
        }

        if (!$user->hasPermission($attribute)) {
            $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

            return false;
        }

        return true;
    }

    private function canJoin(UserEntity $user, TeamEntity $team, ?Vote $vote): bool
    {
        if ($user->isMember($team)) {
            $vote?->addReason('The user is already a member of this team.');

            return false;
        }

        if ($team->isDeactivated) {
            $vote?->addReason('The team is deactivated.');

            return false;
        }

        if ($user->team) {
            $vote?->addReason('The user cannot join a team while belonging to another team.');

            return false;
        }

        if (!$team->isPubliclyJoinable && !$this->teamInvitationRepository->hasPendingInvitation($team, $user)) {
            $vote?->addReason('The team is not publicly joinable and the user has no pending invitation.');

            return false;
        }

        if (!$this->hasPermission($user, PermissionEnum::TEAM_JOIN->value)) {
            $vote?->addReason(sprintf('The user does not have the "%s" permission.', PermissionEnum::TEAM_JOIN->value));

            return false;
        }

        return true;
    }

    private function canLeave(UserEntity $user, TeamEntity $team, ?Vote $vote): bool
    {
        if (!$user->isMember($team)) {
            $vote?->addReason('The user is not a member of this team.');

            return false;
        }

        // A deactivated team needs no captain, and whoever is still on it
        // (a join in the moment of deactivating, older data) must get out.
        if (!$team->isDeactivated && $user->isTeamOwner($team)) {
            $vote?->addReason('The team captain cannot leave the team.');

            return false;
        }

        return true;
    }

    private function canRemoveMember(UserEntity $user, TeamEntity $team, ?Vote $vote): bool
    {
        if ($team->isDeactivated) {
            $vote?->addReason('The team is deactivated.');

            return false;
        }

        // only the captain manages the roster, a permission alone is not enough
        if (!$user->isTeamOwner($team)) {
            $vote?->addReason('Only the team captain can remove members.');

            return false;
        }

        return true;
    }

    private function canInvite(UserEntity $user, TeamEntity $team, string $attribute, ?Vote $vote): bool
    {
        // Nobody can join a deactivated team, so it has no invitations to manage.
        if ($team->isDeactivated) {
            $vote?->addReason('The team is deactivated.');

            return false;
        }

        if ($user->isTeamOwner($team)) {
            return true;
        }

        if (!$user->isMember($team)) {
            $vote?->addReason('Only team members can manage invitations.');

            return false;
        }

        // team members can view invitations by default
        if ($attribute === PermissionEnum::TEAM_INVITATION_VIEW->value) {
            return true;
        }

        if (!$user->hasPermission($attribute)) {
            $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

            return false;
        }

        return true;
    }


    private function canManage(UserEntity $user, TeamEntity $team, string $attribute, ?Vote $vote): bool
    {
        $anyTeamPermission = match ($attribute) {
            PermissionEnum::TEAM_CAPTAIN_EDIT->value => PermissionEnum::TEAM_ANY_EDIT,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value => PermissionEnum::TEAM_ANY_DEACTIVATE,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value => PermissionEnum::TEAM_ANY_DELETE,
            default => throw new LogicException(sprintf('"%s" is not a permission to manage a team.', $attribute)),
        };

        if ($user->hasPermission($anyTeamPermission->value)) {
            return true;
        }

        if (!$user->isTeamOwner($team)) {
            $vote?->addReason('Only the team captain can manage this team.');

            return false;
        }

        if (!$user->hasPermission($attribute)) {
            $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

            return false;
        }

        return true;
    }
}
