<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/** One entry of the home page news: title, date, author, and the whole text. */
final readonly class NewsTeaserViewData
{
    public function __construct(
        public int $id,
        public string $title,
        public DateTimeImmutable $createdAt,
        public string $authorName,
        /**
         * The whole entry as HTML, already sanitized by NewsEntityListener
         * (app.news_content), so safe for |raw; empty when the entry has no text.
         */
        public string $contentHtml,
    ) {
    }
}
