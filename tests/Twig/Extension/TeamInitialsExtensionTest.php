<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Twig\Extension\TeamInitialsExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A team without a picture shows its initials, made from its name (the user,
 * 2026-11-13; docs/design/daylight.md "Team pictures"): letters and digits
 * count, everything else parts the words; the first letter of the first two
 * words, or the first two letters of a single word, in capitals. The same
 * rule as team_initials() in design/_tools/build.py.
 */
final class TeamInitialsExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'two words with a hyphen' => ['Treutel-Olson', 'TO'];
        yield 'a comma and more words' => ['Effertz, Bashirian and Blanda', 'EB'];
        yield 'two words' => ['Mayer Ltd', 'ML'];
        yield 'two words again' => ['Night Shift', 'NS'];
        yield 'one word' => ['Owlbears', 'OW'];
        yield 'digits count' => ['42 Clan', '4C'];
        yield 'letters beyond ASCII' => ['øresund łódź', 'ØŁ'];
        yield 'signs around a word' => ['  --Night--  ', 'NI'];
        yield 'one letter' => ['X', 'X'];
        yield 'an underscore parts words' => ['night_shift', 'NS'];
        yield 'nothing to take' => ['-- !!', ''];
    }

    #[DataProvider('names')]
    public function testTheInitialsOfAName(string $name, string $initials): void
    {
        self::assertSame($initials, (new TeamInitialsExtension())->teamInitials($name));
    }
}
