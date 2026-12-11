<?php

declare(strict_types=1);

namespace App\Service;

use Dom\HTMLDocument;
use Parsedown;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * A team's description as its page shows it: Markdown to HTML, then
 * sanitized (no scripts, no outside pictures; nelmio_security.yaml adds the
 * CSP). Saving (TeamEntityListener) and the Edit page's preview share it, so
 * the preview never promises what saving does not keep.
 */
final readonly class TeamDescriptionRenderer
{
    public function __construct(
        private Parsedown $parsedown,
        // Named, else autowiring passes the default sanitizer.
        #[Target('app.team_description')]
        private HtmlSanitizerInterface $appTeamDescriptionSanitizer,
    ) {
    }

    /** '' for a text without content. */
    public function render(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        return $this->appTeamDescriptionSanitizer->sanitize($this->parsedown->text($markdown));
    }

    /**
     * The pictures render() drops, for the preview to name: the alt text, and
     * the website it is from ('' for this one).
     *
     * @return list<array{name: string, host: string}>
     */
    public function droppedPictures(?string $markdown): array
    {
        if ($markdown === null || trim($markdown) === '') {
            return [];
        }

        $pictures = [];
        $document = HTMLDocument::createFromString('<!doctype html>' . $this->parsedown->text($markdown), LIBXML_NOERROR, 'UTF-8');
        foreach ($document->querySelectorAll('img') as $picture) {
            $host = parse_url((string) $picture->getAttribute('src'), PHP_URL_HOST);
            $pictures[] = ['name' => trim((string) $picture->getAttribute('alt')), 'host' => is_string($host) ? $host : ''];
        }

        return $pictures;
    }
}
