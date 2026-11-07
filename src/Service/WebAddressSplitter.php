<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Splits text a person wrote into plain parts and web addresses, so a
 * template can link the addresses while Twig escapes every part (the user,
 * 2026-11-07; rule "Addresses in written text are links" in
 * docs/design/daylight.md, reference user_text() in design/_tools/build.py).
 *
 * Only http(s) addresses with a host become links. An address of this
 * website (exactly the host and port of DEFAULT_URI, http or https) opens
 * here; any other is external.
 */
final readonly class WebAddressSplitter
{
    // Spaces (also non-breaking), quotes, angle brackets and direction marks end an address.
    private const string ADDRESS = '/(*UCP)https?:\/\/[^\s<>"\x{201C}\x{201D}\x{2018}\x{2019}\x{00AB}\x{00BB}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u';
    private const string TRAILING = ".,;:!?'\u{2026}";

    private string $siteHost;
    private ?int $sitePort;

    public function __construct(
        #[Autowire(env: 'DEFAULT_URI')]
        string $defaultUri,
    ) {
        $this->siteHost = strtolower((string) parse_url($defaultUri, PHP_URL_HOST));
        $this->sitePort = parse_url($defaultUri, PHP_URL_PORT);
    }

    /**
     * @return list<array{text: string}|array{url: string, external: bool}>
     */
    public function split(string $text): array
    {
        if (preg_match_all(self::ADDRESS, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            // Not valid UTF-8: shown as it is, without links.
            return $text === '' ? [] : [['text' => $text]];
        }

        $parts = [];
        $plain = '';
        $offset = 0;
        foreach ($matches[0] as [$match, $start]) {
            $url = $this->addressEnd($match);
            $host = parse_url($url, PHP_URL_HOST);
            if (!\is_string($host) || $host === '') {
                continue;
            }
            $plain .= substr($text, $offset, $start - $offset);
            if ($plain !== '') {
                $parts[] = ['text' => $plain];
                $plain = '';
            }
            $parts[] = ['url' => $url, 'external' => !$this->isThisSite($url, $host)];
            $offset = $start + \strlen($url);
        }
        $plain .= substr($text, $offset);
        if ($plain !== '') {
            $parts[] = ['text' => $plain];
        }

        return $parts;
    }

    /**
     * Punctuation right after an address is not part of it; a closing
     * bracket is, when the address opened it (as GitHub's extended
     * autolinks: https://github.github.com/gfm/#extended-autolink-path-validation).
     */
    private function addressEnd(string $url): string
    {
        while ($url !== '') {
            $last = mb_substr($url, -1);
            $strip = str_contains(self::TRAILING, $last)
                || ($last === ')' && substr_count($url, ')') > substr_count($url, '('))
                || ($last === ']' && substr_count($url, ']') > substr_count($url, '['));
            if (!$strip) {
                break;
            }
            $url = mb_substr($url, 0, -1);
        }

        return $url;
    }

    /** Exactly the host (and port) of DEFAULT_URI; "www." is another host (the user, 2026-11-07). */
    private function isThisSite(string $url, string $host): bool
    {
        return strtolower($host) === $this->siteHost
            && parse_url($url, PHP_URL_PORT) === $this->sitePort
            && parse_url($url, PHP_URL_USER) === null;
    }
}
