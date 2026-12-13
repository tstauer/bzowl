<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Waits in the transport while a new private message may still be read on the
 * website. Names the player only: what is due is decided when it arrives.
 */
final readonly class SendUnreadMessagesEmailMessage
{
    public function __construct(
        public int $userId,
    ) {}
}
