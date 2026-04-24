<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class TeamMemberViewData
{
    public function __construct(
        public int $id,
        public string $username,
        public bool $isOwner,
    ) {
    }
}
