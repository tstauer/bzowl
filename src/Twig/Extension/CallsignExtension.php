<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * A callsign that may break at its own seams (design/daylight/README.md
 * "Roster: 17 members and a long callsign"; the user, 2026-10-31): after "."
 * or "_", and before a capital that follows a small letter, with three
 * letters or more on each side. CSS cannot find these places, so they are
 * written as <wbr>, which adds no sign: a copied callsign stays exact, and a
 * screen reader reads it whole. Elsewhere it breaks only where a piece does
 * not fit (overflow-wrap). The same rule as callsign() in
 * design/_tools/build.py.
 *
 * For element text only, never in an attribute: the result is HTML.
 */
final class CallsignExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            // Escapes each piece itself, so the joined result is safe.
            new TwigFilter('callsign', [$this, 'callsign'], ['is_safe' => ['html']]),
        ];
    }

    public function callsign(string $name): string
    {
        $chars = mb_str_split($name);
        $cuts = [];
        foreach ($chars as $i => $char) {
            if ($i > 0 && \in_array($chars[$i - 1], ['.', '_'], true)) {
                $cuts[] = $i;
            } elseif ($i > 0 && preg_match('/^\p{Lu}$/u', $char) && preg_match('/^\p{Ll}$/u', $chars[$i - 1])) {
                $cuts[] = $i;
            }
        }

        $pieces = [];
        $start = 0;
        foreach (array_unique($cuts) as $cut) {
            if ($this->letters(\array_slice($chars, $start, $cut - $start)) >= 3
                && $this->letters(\array_slice($chars, $cut)) >= 3) {
                $pieces[] = implode('', \array_slice($chars, $start, $cut - $start));
                $start = $cut;
            }
        }
        $pieces[] = implode('', \array_slice($chars, $start));

        return implode('<wbr>', array_map(
            static fn (string $piece): string => htmlspecialchars($piece, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
            $pieces,
        ));
    }

    /**
     * @param list<string> $chars
     */
    private function letters(array $chars): int
    {
        return \count(preg_grep('/^[\p{L}\p{N}]$/u', $chars));
    }
}
