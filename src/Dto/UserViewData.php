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
        public ?string $location,
        public ?string $timezone,
        public string $description,
        public ?string $adminComments,
        public ?string $avatarFilename,
        public ?string $bzbbId,
        public ?string $bzbbProfileUrl,
    ) {
    }
}
