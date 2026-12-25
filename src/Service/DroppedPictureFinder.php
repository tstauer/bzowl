<?php

declare(strict_types=1);

namespace App\Service;

use Dom\HTMLDocument;
use Parsedown;

/**
 * The pictures in a Markdown text, for a preview to name: saving removes
 * every one (docs/design/daylight.md "Pictures from other sites").
 */
final readonly class DroppedPictureFinder
{
    public function __construct(private Parsedown $parsedown)
    {
    }

    /** @return list<array{name: string, host: string}> the alt text, and the website it is from ('' for this one) */
    public function find(string $markdown): array
    {
        if (trim($markdown) === '') {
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
