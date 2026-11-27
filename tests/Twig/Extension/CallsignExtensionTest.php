<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Twig\Extension\CallsignExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * A callsign may break at its own seams (design/daylight/README.md "Roster:
 * 17 members and a long callsign"; the user, 2026-10-31): after "." or "_",
 * and before a capital that follows a small letter, with three letters or
 * more on each side. <wbr> adds no sign, so a copied callsign stays exact.
 * The same cases as callsign() in design/_tools/build.py, so the two copies
 * of the rule cannot drift apart unseen.
 */
final class CallsignExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function callsigns(): iterable
    {
        yield 'a dot' => ['candido.herzog', 'candido.<wbr>herzog'];
        yield 'underscores and capitals' => ['xX_ThunderPyramidTeleporter_Xx', 'xX_Thunder<wbr>Pyramid<wbr>Teleporter_Xx'];
        yield 'too short before the dot' => ['mo.otto', 'mo.otto'];
        yield 'too short after the underscore' => ['Zoë_K', 'Zoë_K'];
        yield 'no seam' => ['vhackett', 'vhackett'];
        yield 'an underscore between words' => ['nth_degree', 'nth_<wbr>degree'];
        yield 'letters beyond ASCII' => ['ИванПетров', 'Иван<wbr>Петров'];
        yield 'a letter with a combining mark stays whole' => ["Zoe\u{0308}_Kellerman", "Zoe\u{0308}_<wbr>Kellerman"];
        yield 'HTML is text' => ['<b>bold</b>_tag', '&lt;b&gt;bold&lt;/b&gt;_<wbr>tag'];
    }

    #[DataProvider('callsigns')]
    public function testACallsignBreaksAtItsSeams(string $name, string $html): void
    {
        self::assertSame($html, (new CallsignExtension())->callsign($name));
    }

    public function testTwigPrintsItUnescapedOnce(): void
    {
        $twig = new Environment(new ArrayLoader(['t' => '{{ name|callsign }}']));
        $twig->addExtension(new CallsignExtension());

        self::assertSame('abc&amp;d.<wbr>efgh', $twig->render('t', ['name' => 'abc&d.efgh']));
    }
}
