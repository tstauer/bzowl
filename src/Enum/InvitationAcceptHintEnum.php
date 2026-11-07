<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The way off one's own team before an invitation can be accepted.
 */
enum InvitationAcceptHintEnum: string
{
    case LEAVE = 'leave';
    // A captain with members hands the captaincy over first, then leaves.
    case HAND_OVER = 'hand_over';
    // The only member deletes the team, or deactivates it once it has matches.
    case DELETE = 'delete';
    case DEACTIVATE = 'deactivate';
}
