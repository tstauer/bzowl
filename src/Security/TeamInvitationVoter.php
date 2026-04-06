<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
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

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof UserEntity) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return match ($attribute) {
            PermissionEnum::TEAM_INVITATION_ACCEPT->value,
            PermissionEnum::TEAM_INVITATION_DECLINE->value => $this->canRespond($user, $subject),
            PermissionEnum::TEAM_INVITATION_REVOKE->value => $this->canRevoke($user, $subject),
            default => false,
        };
    }

    private function canRespond(UserEntity $user, TeamInvitationEntity $invitation): bool
    {
        return $invitation->invitedUser->id === $user->id && $invitation->isPending();
    }

    private function canRevoke(UserEntity $user, TeamInvitationEntity $invitation): bool
    {
        if (!$invitation->isPending()) {
            return false;
        }

        if ($user->isTeamOwner($invitation->team)) {
            return true;
        }

        return $user->isMember($invitation->team) && $user->hasPermission(PermissionEnum::TEAM_INVITATION_REVOKE->value);
    }
}
