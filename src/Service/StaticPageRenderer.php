<?php

declare(strict_types=1);

namespace App\Service;

use Parsedown;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * A text the league writes itself as its page shows it: Markdown to HTML,
 * cleaned like a news entry. Saving (StaticPagesService) and the preview
 * share it, so the preview never promises what saving does not keep.
 */
final readonly class StaticPageRenderer
{
    public function __construct(
        private Parsedown $parsedown,
        // Named, else autowiring passes the default sanitizer.
        #[Target('app.news_content')]
        private HtmlSanitizerInterface $appNewsContentSanitizer,
    ) {
    }

    /** '' when nothing is left to read, such as for a picture alone. */
    public function render(string $markdown): string
    {
        $html = $this->clean($this->parsedown->text($markdown));

        return mb_trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)) === '' ? '' : $html;
    }

    /** HTML of the old website, made safe to stand inside another page. */
    public function clean(string $html): string
    {
        return $this->appNewsContentSanitizer->sanitize($html);
    }

    /** For a cleaned text beside a form: a click must not leave the page with what was typed. */
    public static function openLinksInNewTab(string $cleanHtml): string
    {
        return (string) preg_replace('#<a(?=\s)#', '<a target="_blank" rel="noopener"', $cleanHtml);
    }
}
