<?php

declare(strict_types=1);

namespace App\Service;

/**
 * The maps to choose from: no list of their own, but the names of the matches,
 * read through the referees' rules (MapRules). Each map stands there once.
 */
final readonly class PlayedMaps
{
    /**
     * @param array<array-key, string> $names folded map => its name, by the alphabet
     * @param array<array-key, list<string>> $reported folded map => the names its matches have
     */
    private function __construct(private array $names, private array $reported, private MapRules $rules)
    {
    }

    /** @param list<string> $reported the names the matches have */
    public static function of(array $reported, MapRules $rules): self
    {
        $names = [];
        $byMap = [];
        foreach ($reported as $name) {
            $map = $rules->resolve($name);
            $key = NameFolding::fold($map);
            $names[$key] = $map;
            $byMap[$key][] = $name;
        }
        ksort($names, SORT_STRING);

        return new self($names, $byMap, $rules);
    }

    /** @return array<array-key, string> folded map => its name, by the alphabet */
    public function names(): array
    {
        return $this->names;
    }

    /** The map somebody asks for, as the list writes it; an unknown one stays as asked. */
    public function spelling(string $asked): string
    {
        $asked = trim($asked);
        // What the list offers is a map already: in a circle of rules it would become the other one.
        return $this->names[NameFolding::fold($asked)]
            ?? $this->names[NameFolding::fold($this->rules->resolve($asked))]
            ?? $this->rules->resolve($asked);
    }

    /**
     * The names to look for in the matches. Never empty: a name unknown here is
     * asked for as it is, as a database can take two spellings for one and have
     * named the other.
     *
     * @return non-empty-list<string>
     */
    public function reportedAs(string $asked): array
    {
        $map = $this->spelling($asked);

        return $this->reported[NameFolding::fold($map)] ?? [$map];
    }
}
