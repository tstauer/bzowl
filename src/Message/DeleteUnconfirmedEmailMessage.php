<?php

declare(strict_types=1);

namespace App\Message;

/** Waits in the transport until the confirmation link sent at "since" (Unix time) has ended. */
final readonly class DeleteUnconfirmedEmailMessage
{
    public function __construct(
        public int $userId,
        public int $since,
    ) {}
}
