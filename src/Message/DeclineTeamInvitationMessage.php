<?php

declare(strict_types=1);

namespace App\Message;

final readonly class DeclineTeamInvitationMessage
{
    public function __construct(
        public int $invitationId,
        public int $userId,
    ) {}
}
