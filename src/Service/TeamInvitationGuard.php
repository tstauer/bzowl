<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationRefusalEnum;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;

/**
 * Why an invitation cannot be made, or null. The worker refuses with it and
 * the inviter's page names the same reason, so the two cannot drift apart.
 */
final readonly class TeamInvitationGuard
{
    public function refusal(TeamEntity $team, UserEntity $invitedUser, UserEntity $inviter): ?InvitationRefusalEnum
    {
        // First: deactivating takes every member off the team, so the
        // inviter would otherwise hear they left it.
        if ($team->isDeactivated) {
            return InvitationRefusalEnum::TEAM_DEACTIVATED;
        }

        // Only active players, as the player page offers it.
        if ($invitedUser->status !== UserStatusEnum::ACTIVE) {
            return InvitationRefusalEnum::PLAYER_INACTIVE;
        }

        if ($inviter->team?->id !== $team->id) {
            return InvitationRefusalEnum::INVITER_LEFT_TEAM;
        }

        if (!$inviter->isTeamOwner($team) && !$inviter->hasPermission(PermissionEnum::TEAM_INVITE_CREATE->value)) {
            return InvitationRefusalEnum::INVITER_MAY_NOT_INVITE;
        }

        return null;
    }
}
