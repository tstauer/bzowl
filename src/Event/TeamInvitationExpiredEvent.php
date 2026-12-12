<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamInvitationEntity;

/** An invitation expired without an answer. */
final readonly class TeamInvitationExpiredEvent
{
    public function __construct(
        public TeamInvitationEntity $invitation,
    ) {
    }
}
