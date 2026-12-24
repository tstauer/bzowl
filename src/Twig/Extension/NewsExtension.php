<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Service\HomePageService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * {{ entry.content|headings_below(2) }}: the text of a news entry whose title
 * is an <h2>, with the author's own headings below it.
 */
final class NewsExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            // Safe: a news text went through the app.news_content sanitizer
            // (NewsEntityListener); only EDIT_STATIC_PAGES may write a static page.
            new TwigFilter('headings_below', HomePageService::shiftHeadings(...), ['is_safe' => ['html']]),
        ];
    }
}
