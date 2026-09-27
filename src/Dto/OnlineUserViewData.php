<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/** A player in the "Online now" block: the list row data plus the heartbeat age. */
final readonly class OnlineUserViewData
{
    public function __construct(
        public UserViewData $user,
        public DateTimeImmutable $lastSeenAt,
        public int $minutesAgo,
    ) {
    }
}
