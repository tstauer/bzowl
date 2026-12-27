<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Which name of a map counts as which, as referees decided. The matches keep the
 * name they were reported with and are read through these rules, so taking a rule
 * back undoes it exactly.
 */
final readonly class MapRules
{
    /** @param array<string, string> $names folded alias => the name it counts as */
    private function __construct(private array $names)
    {
    }

    /** @param iterable<string|int, string> $rules alias => name */
    public static function of(iterable $rules): self
    {
        $names = [];
        foreach ($rules as $alias => $name) {
            $names[NameFolding::fold((string) $alias)] = $name;
        }

        return new self($names);
    }

    /** The map a name counts as, through as many rules as there are; the name itself without one. */
    public function resolve(string $name): string
    {
        $key = NameFolding::fold($name);
        // Two referees at the same moment can lead two maps to each other.
        $seen = [];
        while (isset($this->names[$key])) {
            $seen[$key] = true;
            $next = $this->names[$key];
            $key = NameFolding::fold($next);
            if (isset($seen[$key])) {
                break;
            }
            $name = $next;
        }

        return $name;
    }
}
