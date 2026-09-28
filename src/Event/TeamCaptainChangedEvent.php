<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;

final readonly class TeamCaptainChangedEvent
{
    public function __construct(
        public TeamEntity $team,
        public UserEntity $newCaptain,
        public UserEntity $previousCaptain,
        public UserEntity $changedBy,
    ) {
    }
}
