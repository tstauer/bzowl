<?php

declare(strict_types=1);

namespace App\Service\Import;

use DateTimeImmutable;
use SensitiveParameter;

/** A private message of an old website. */
final readonly class OldMessage
{
    /** @param list<OldMessageCopy> $copies */
    public function __construct(
        public int $id,
        /** Null for one the website wrote itself. */
        public ?int $sender,
        #[SensitiveParameter]
        public string $subject,
        #[SensitiveParameter]
        public string $text,
        public ?DateTimeImmutable $sentAt,
        /** The message it answers. */
        public ?int $parent,
        public array $copies,
    ) {
    }
}
