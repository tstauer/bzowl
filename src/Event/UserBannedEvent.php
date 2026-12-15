<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\UserBanEntity;

final readonly class UserBannedEvent
{
    public function __construct(
        public UserBanEntity $ban,
    ) {
    }
}
