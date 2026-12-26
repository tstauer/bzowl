<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;

/** The picture of a player or a team on an old website. */
final readonly class OldPicture
{
    /** @param class-string<UserEntity|TeamEntity> $class */
    public function __construct(
        public string $class,
        public int $id,
        /** For the report. */
        public string $name,
        /** A path on the old website, or a whole address. */
        public string $address,
    ) {
    }
}
