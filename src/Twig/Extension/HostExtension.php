<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * The host of a game server that may break before its dots (design/daylight/README.md
 * "Server list: an address breaks before its dots"; the user, 2026-12-28).
 * People type an address off the page: broken inside a label, it leaves them
 * unsure whether a sign is missing. A line that starts with a dot says that
 * the address goes on. The places are written as <wbr>, which adds no sign,
 * so a copied address stays exact. An address of numbers stays whole.
 *
 * For element text only, never in an attribute: the result is HTML.
 */
final class HostExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            // Escapes each piece itself, so the joined result is safe.
            new TwigFilter('host', [$this, 'host'], ['is_safe' => ['html']]),
        ];
    }

    public function host(string $host): string
    {
        $numbers = 1 === preg_match('/^[\d.]+$/', $host);
        $pieces = $numbers ? [$host] : (preg_split('/(?=\.)/', $host, -1, \PREG_SPLIT_NO_EMPTY) ?: [$host]);

        return implode('<wbr>', array_map(
            static fn (string $piece): string => htmlspecialchars($piece, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
            $pieces,
        ));
    }
}
