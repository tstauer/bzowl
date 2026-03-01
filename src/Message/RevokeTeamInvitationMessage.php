<?php

declare(strict_types=1);

namespace App\Message;

final readonly class RevokeTeamInvitationMessage
{
    public function __construct(
        public int $invitationId,
        public int $revokerId,
    ) {}
}
