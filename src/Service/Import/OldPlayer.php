<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Enum\UserStatusEnum;
use DateTimeImmutable;

/** An account of an old website, its values already translated into ours. */
final readonly class OldPlayer
{
    public function __construct(
        public int $id,
        public string $name,
        /** '' when unknown: nobody can log in with such an account. */
        public string $forumNumber,
        public UserStatusEnum $status,
        public ?DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $lastLoginAt,
        public ?string $country = null,
        public ?string $timezone = null,
        public string $description = '',
        public string $adminComments = '',
    ) {
    }
}
