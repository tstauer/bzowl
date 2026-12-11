<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamInvitationEntity;

final readonly class TeamInvitationCreatedEvent
{
    public function __construct(
        public TeamInvitationEntity $invitation,
        /** The inviter's note for the private message; empty for none. */
        public string $note = '',
    ) {
    }
}
