<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Enum\MatchTypeEnum;
use DateTimeImmutable;

/** A match of an old website, its values already translated into ours. */
final readonly class OldMatch
{
    /** @param array{OldMatchSide, OldMatchSide} $sides */
    public function __construct(
        public int $id,
        public MatchTypeEnum $type,
        public ?DateTimeImmutable $playedAt,
        public int $minutes,
        /** Null when unknown. */
        public ?int $enteredBy,
        public ?DateTimeImmutable $enteredAt,
        public array $sides,
        /** Null when unknown. */
        public ?string $map = null,
    ) {
    }
}
