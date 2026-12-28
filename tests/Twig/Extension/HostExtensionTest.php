<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Twig\Extension\HostExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The host of a game server may break before its dots (design/daylight/README.md
 * "Server list: an address breaks before its dots", 2026-12-28). People type
 * an address off the page, so it never breaks inside a label, and <wbr> adds
 * no sign: a copied address stays exact.
 */
final class HostExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function hosts(): iterable
    {
        yield 'before each dot' => ['league.example.org', 'league<wbr>.example<wbr>.org'];
        yield 'one label' => ['localhost', 'localhost'];
        yield 'a short label' => ['bz.example.net', 'bz<wbr>.example<wbr>.net'];
        yield 'an address of numbers stays whole' => ['192.168.1.10', '192.168.1.10'];
        yield 'not before the first sign' => ['.example.org', '.example<wbr>.org'];
        yield 'HTML is text' => ['<b>.example.org', '&lt;b&gt;<wbr>.example<wbr>.org'];
    }

    #[DataProvider('hosts')]
    public function testAHostBreaksBeforeItsDots(string $host, string $html): void
    {
        self::assertSame($html, (new HostExtension())->host($host));
    }

    public function testTwigPrintsItUnescapedOnce(): void
    {
        $twig = new Environment(new ArrayLoader(['t' => '{{ host|host }}:{{ port }}']));
        $twig->addExtension(new HostExtension());

        self::assertSame('a&amp;b<wbr>.example<wbr>.org:5154', $twig->render('t', ['host' => 'a&b.example.org', 'port' => 5154]));
    }
}
