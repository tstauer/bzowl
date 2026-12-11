<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

final readonly class TeamMemberViewData
{
    public function __construct(
        public int $id,
        public string $username,
        public bool $isOwner,
        public ?string $country = null,
        /** The last visit, as on the player list (UserPresenceRepository::lastSeen). */
        public ?DateTimeImmutable $lastSeenAt = null,
        public bool $canBeRemoved = false,
        public ?string $avatarFilename = null,
    ) {
    }
}
