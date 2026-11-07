<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\WebAddressSplitter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Web addresses in a message become links (the user, 2026-11-07; the
 * reference is user_text() in design/_tools/build.py, rule "Addresses in
 * written text are links" in docs/design/daylight.md). The splitter returns
 * parts, not HTML, so Twig escapes everything.
 */
final class WebAddressSplitterTest extends TestCase
{
    private function splitter(): WebAddressSplitter
    {
        return new WebAddressSplitter('https://league.test');
    }

    public function testAnAddressOfThisWebsiteIsALinkThatOpensHere(): void
    {
        self::assertSame(
            [
                ['text' => 'Open '],
                ['url' => 'https://league.test/teams/7/show#invitation', 'external' => false],
                ['text' => '.'],
            ],
            $this->splitter()->split('Open https://league.test/teams/7/show#invitation.'),
        );
    }

    public function testAnAddressOfAnotherSiteIsExternal(): void
    {
        self::assertSame(
            [['text' => 'Map: '], ['url' => 'https://forums.bzflag.org/viewtopic.php?t=4521', 'external' => true]],
            $this->splitter()->split('Map: https://forums.bzflag.org/viewtopic.php?t=4521'),
        );
    }

    public function testTextWithoutAnAddressIsOnePart(): void
    {
        self::assertSame([['text' => "Hi both,\n\nsee you"]], $this->splitter()->split("Hi both,\n\nsee you"));
        self::assertSame([], $this->splitter()->split(''));
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideWhereAnAddressEnds(): iterable
    {
        yield 'full stop' => ['see https://a.example/x.', 'https://a.example/x'];
        yield 'own bracket' => ['see https://en.wikipedia.org/wiki/Capture_(game).', 'https://en.wikipedia.org/wiki/Capture_(game)'];
        yield 'sentence bracket' => ['(see https://a.example/x)', 'https://a.example/x'];
        yield 'square bracket' => ['[https://a.example/x]', 'https://a.example/x'];
        yield 'typographic quotes' => ['“https://a.example/x”', 'https://a.example/x'];
        yield 'ellipsis' => ['https://a.example/x…', 'https://a.example/x'];
        yield 'quote and mark' => ["'https://a.example/x'!", 'https://a.example/x'];
        yield 'angle bracket' => ['<https://a.example/x>', 'https://a.example/x'];
        yield 'direction mark' => ["https://a.example/x\u{202E}gnp.exe", 'https://a.example/x'];
        yield 'non-breaking space' => ["https://a.example/x\u{00A0}next", 'https://a.example/x'];
    }

    #[DataProvider('provideWhereAnAddressEnds')]
    public function testWhereAnAddressEnds(string $text, string $url): void
    {
        $links = array_values(array_filter($this->splitter()->split($text), static fn(array $part): bool => isset($part['url'])));

        self::assertSame($url, $links[0]['url'] ?? null);
        self::assertSame($text, implode('', array_map(static fn(array $part): string => $part['url'] ?? $part['text'], $this->splitter()->split($text))));
    }

    /** @return iterable<string, array{string}> */
    public static function provideNoAddress(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'mailto' => ['mailto:a@b.example'];
        yield 'bare www' => ['www.example.org'];
        yield 'no host' => ['https://.'];
        yield 'invalid UTF-8' => ["https://a.example/\xC3("];
    }

    #[DataProvider('provideNoAddress')]
    public function testNothingElseBecomesALink(string $text): void
    {
        self::assertSame([['text' => $text]], $this->splitter()->split($text));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function provideHosts(): iterable
    {
        yield 'http' => ['http://league.test/teams', false];
        yield 'upper case' => ['https://LEAGUE.test/', false];
        yield 'www is another host' => ['https://www.league.test/', true];
        yield 'starts alike' => ['https://league.test.evil.example/', true];
        yield 'user part' => ['https://league.test@evil.example/', true];
        yield 'other port' => ['https://league.test:8443/', true];
    }

    #[DataProvider('provideHosts')]
    public function testThisWebsiteByItsExactHost(string $url, bool $external): void
    {
        self::assertSame([['url' => $url, 'external' => $external]], $this->splitter()->split($url));
    }
}
