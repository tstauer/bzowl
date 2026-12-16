<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * How many messages in a player's inbox are unread. The browser remembers it
 * between pages (assets/lib/unread_count.js), so it says whose count it is and
 * when it was counted: the browser never shows it to another player, and never
 * takes an older count for a newer one.
 */
final readonly class UnreadInboxViewData
{
    public function __construct(
        public int $viewerId,
        public int $count,
        /** Milliseconds since 1970, as JavaScript counts. */
        public int $countedAt,
    ) {
    }
}
