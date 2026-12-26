<?php

declare(strict_types=1);

namespace App\Service\Import;

final readonly class OldMatchSide
{
    /** @param list<int> $players */
    public function __construct(
        public ?int $team,
        public ?string $color,
        public int $score,
        public array $players = [],
    ) {
    }

    public function equals(self $other): bool
    {
        return $this->team !== null ? $this->team === $other->team : $other->team === null && $this->color === $other->color;
    }
}
