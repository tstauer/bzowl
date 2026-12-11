<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

final readonly class UserViewData
{
    public function __construct(
        public int $id,
        public string $username,
        public ?string $teamName,
        public ?int $teamId,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $lastLoginAt,
        public ?string $country,
        public ?string $timezone,
        public string $description,
        public ?string $adminComments,
        public ?string $avatarFilename,
        public ?string $bzbbId,
        public ?string $bzbbProfileUrl,
        // Only where a page shows them (player list, profile); null elsewhere.
        public ?float $activity = null,
        public ?int $matchesPlayed = null,
        // The player list's "Last seen": the latest heartbeat or login; null when never.
        public ?DateTimeImmutable $lastSeenAt = null,
        // The player list's Rating: the latest rated match, else the start rating.
        public ?int $rating = null,
    ) {
    }
}
