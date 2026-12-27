<?php

declare(strict_types=1);

namespace App\Dto;

/** A name of a map on the page "Maps". */
final readonly class MapListEntryViewData
{
    /** @param list<string> $includes the names that count as this map, by the alphabet */
    public function __construct(
        public string $name,
        /** With those of the names it includes; an alias has its own only. */
        public int $matches,
        /** The map its matches show; null when the name stands for itself. */
        public ?string $countsAs,
        /** The rule to take back; null without one. */
        public ?int $ruleId,
        public array $includes,
    ) {
    }
}
