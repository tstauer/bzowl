<?php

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
        public string $description,
        /** @var ?array<int, TeamMemberViewData> */
        public ?array $members,
        public bool $isPubliclyJoinable,
        public bool $canEdit,
        public bool $canDelete,
    ) {
    }
}
