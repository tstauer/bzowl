<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamInvitationEntity;

final readonly class TeamInvitationAcceptedEvent
{
    public function __construct(
        public TeamInvitationEntity $invitation,
    ) {
    }
}
