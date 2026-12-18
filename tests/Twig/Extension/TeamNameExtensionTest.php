<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Twig\Extension\TeamNameExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * A team's name in a sentence breaks at its spaces, not at a hyphen
 * (design/daylight); a word longer than a phone's line may break there.
 */
final class TeamNameExtensionTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'a hyphen' => ['Treutel-Olson', '<span class="nobr">Treutel-Olson</span>'];
        yield 'no hyphen' => ['Wilkinson, Swift and Fadel', 'Wilkinson, Swift and Fadel'];
        yield 'one word of several' => ['The Howe-Ernser Club', 'The <span class="nobr">Howe-Ernser</span> Club'];
        yield 'longer than a line' => ['Pfannerstill-Hackett-Schneider', 'Pfannerstill-Hackett-Schneider'];
        yield 'counted in letters, not bytes' => ['Žižková-Šárková', '<span class="nobr">Žižková-Šárková</span>'];
        yield 'HTML is text' => ['<b>-x & y', '<span class="nobr">&lt;b&gt;-x</span> &amp; y'];
    }

    #[DataProvider('names')]
    public function testATeamNameStaysWholeAtItsHyphen(string $name, string $html): void
    {
        $twig = new Environment(new ArrayLoader(['t' => '{{ name|team_name }}']));
        $twig->addExtension(new TeamNameExtension());

        self::assertSame($html, $twig->render('t', ['name' => $name]));
    }
}
