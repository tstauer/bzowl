<?php

declare(strict_types=1);

namespace App\Service\Import;

/** A game server of an old website. */
final readonly class OldServer
{
    public function __construct(
        public int $id,
        public string $name,
        public string $host,
        public int $port,
        public string $owner,
    ) {
    }
}
