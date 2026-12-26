<?php

declare(strict_types=1);

namespace App\Service\Import;

/** Who can read a message; the one of its sender is in their "Sent". */
final readonly class OldMessageCopy
{
    public function __construct(
        public int $player,
        public bool $isRead,
        /** An answer still reaches the player, but they do not see the message. */
        public bool $isDeleted = false,
    ) {
    }
}
