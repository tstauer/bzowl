<?php

declare(strict_types=1);

namespace App\Service\Import;

use DateTimeImmutable;

/** A team of an old website, its values already translated into ours. */
final readonly class OldTeam
{
    public function __construct(
        public int $id,
        public string $name,
        public ?DateTimeImmutable $createdAt,
        /** Deactivated here, without a captain and members. */
        public bool $isGone,
        public bool $isJoinable = false,
        public ?int $leader = null,
        /** Markdown. */
        public string $description = '',
    ) {
    }
}
