<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class TeamInvitationVoter extends Voter
{
    use AdminVoterTrait;

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!$subject instanceof TeamInvitationEntity) {
            return false;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_INVITATION_ACCEPT->value,
            PermissionEnum::TEAM_INVITATION_DECLINE->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value => true,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof UserEntity) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_INVITATION_ACCEPT->value,
            PermissionEnum::TEAM_INVITATION_DECLINE->value => $this->canRespond($user, $subject, $vote),
            PermissionEnum::TEAM_INVITATION_REVOKE->value => $this->canRevoke($user, $subject, $vote),
            default => false,
        };
    }

    private function canRespond(UserEntity $user, TeamInvitationEntity $invitation, ?Vote $vote): bool
    {
        if ($invitation->invitedUser->id !== $user->id) {
            $vote?->addReason('Only the invited user can respond to this invitation.');

            return false;
        }

        if (!$invitation->isPending()) {
            $vote?->addReason('The invitation is no longer pending.');

            return false;
        }

        if ($invitation->team->isDeactivated) {
            $vote?->addReason('The team is deactivated.');

            return false;
        }

        return true;
    }

    private function canRevoke(UserEntity $user, TeamInvitationEntity $invitation, ?Vote $vote): bool
    {
        if (!$invitation->isPending()) {
            $vote?->addReason('The invitation is no longer pending.');

            return false;
        }

        if ($user->isTeamOwner($invitation->team)) {
            return true;
        }

        if (!$user->isMember($invitation->team) || !$user->hasPermission(PermissionEnum::TEAM_INVITATION_REVOKE->value)) {
            $vote?->addReason('Only the team captain or a team member with the revoke permission can revoke this invitation.');

            return false;
        }

        return true;
    }
}
