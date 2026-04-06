<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamInvitationEntity;

final readonly class TeamInvitationDeclinedEvent
{
    public function __construct(
        public TeamInvitationEntity $invitation,
    ) {
    }
}
