<?php

declare(strict_types=1);

namespace App\Message;

final readonly class InviteUserToTeamMessage
{
    public function __construct(
        public int $teamId,
        public int $invitedUserId,
        public int $inviterId,
        /** The inviter's own words for the private message; empty for none. */
        public string $note = '',
    ) {}
}
