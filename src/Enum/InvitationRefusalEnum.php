<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Why an invitation cannot be made; each value names its text
 * (team.message.invitation_refused.<value>).
 */
enum InvitationRefusalEnum: string
{
    case TEAM_DEACTIVATED = 'team_deactivated';
    case PLAYER_INACTIVE = 'player_inactive';
    case INVITER_LEFT_TEAM = 'inviter_left_team';
    case INVITER_MAY_NOT_INVITE = 'inviter_may_not_invite';
}
