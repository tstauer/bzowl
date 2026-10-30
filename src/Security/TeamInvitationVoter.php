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

        // Answering is the invited player's own choice, so admins get no say in it.
        return match ($attribute) {
            PermissionEnum::TEAM_INVITATION_ACCEPT->value => $this->canAccept($user, $subject, $vote),
            PermissionEnum::TEAM_INVITATION_DECLINE->value => $this->canRespond($user, $subject, $vote),
            PermissionEnum::TEAM_INVITATION_REVOKE->value => $this->isAdmin($user) || $this->canRevoke($user, $subject, $vote),
            default => false,
        };
    }

    /**
     * Anyone may be invited, but a player can be on one team only. The worker
     * asks this too, so the Accept button and the worker cannot disagree.
     */
    private function canAccept(UserEntity $user, TeamInvitationEntity $invitation, ?Vote $vote): bool
    {
        if (!$this->canRespond($user, $invitation, $vote)) {
            return false;
        }

        if ($user->team !== null) {
            $vote?->addReason('The player is on a team and has to leave it before accepting.');

            return false;
        }

        return true;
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
