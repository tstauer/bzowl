<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class TeamViewData
{
    public function __construct(
        public int $id,
        public string $name,
        public float $activity,
        public int $score,
        public int $memberCount,
        public string $ownerName,
        public ?string $logoUrl,
        public ?string $avatarFilename,
        public string $description,
        /** @var ?array<int, TeamMemberViewData> */
        public ?array $members,
        public bool $isPubliclyJoinable,
        public bool $hasMatches,
        public bool $canEdit,
        public bool $canDeactivate,
        public bool $canDelete,
        /** Its page answers "not found"; links lead elsewhere (the leave page's Cancel). */
        public bool $isDeactivated = false,
    ) {
    }
}
