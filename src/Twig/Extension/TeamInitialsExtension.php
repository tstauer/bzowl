<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * A team's initials, shown when it has no picture (docs/design/daylight.md
 * "Team pictures"; the user, 2026-11-13): letters and digits count,
 * everything else parts the words; the first letter of the first two words,
 * or the first two letters of a single word, in capitals. The same rule as
 * team_initials() in design/_tools/build.py.
 */
final class TeamInitialsExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('team_initials', [$this, 'teamInitials']),
        ];
    }

    public function teamInitials(string $name): string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $name, $matches);
        $words = $matches[0];

        $initials = match (true) {
            \count($words) >= 2 => mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1),
            \count($words) === 1 => mb_substr($words[0], 0, 2),
            default => '',
        };

        return mb_strtoupper($initials);
    }
}
