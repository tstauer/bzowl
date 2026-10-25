<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamInvitationEntity;

/**
 * A player tried to accept an invitation of a team that was deactivated in
 * the meantime. The invitation is deleted and the player stays teamless.
 */
final readonly class TeamInvitationWithdrawnEvent
{
    public function __construct(
        public TeamInvitationEntity $invitation,
    ) {
    }
}
