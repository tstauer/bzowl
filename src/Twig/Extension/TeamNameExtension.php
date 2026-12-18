<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * A team's name in a sentence or a title: it breaks at its spaces, not at a
 * hyphen, as team_name() in design/_tools/build.py. A hyphenated word longer
 * than a phone's line stays breakable, so it never runs out of its card.
 */
final class TeamNameExtension extends AbstractExtension
{
    /** Letters that fit a line at 320 px. */
    private const int LINE = 15;

    public function getFilters(): array
    {
        return [
            new TwigFilter('team_name', [$this, 'teamName'], ['is_safe' => ['html']]),
        ];
    }

    public function teamName(string $name): string
    {
        $words = array_map(static function (string $word): string {
            $html = htmlspecialchars($word, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            return str_contains($word, '-') && mb_strlen($word) <= self::LINE ? '<span class="nobr">' . $html . '</span>' : $html;
        }, explode(' ', $name));

        return implode(' ', $words);
    }
}
