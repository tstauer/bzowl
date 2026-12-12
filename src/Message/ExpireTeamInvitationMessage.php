<?php

declare(strict_types=1);

namespace App\Message;

/** Waits in the transport until the invitation has expired (TeamInvitationExpirySubscriber). */
final readonly class ExpireTeamInvitationMessage
{
    public function __construct(
        public int $invitationId,
    ) {}
}
