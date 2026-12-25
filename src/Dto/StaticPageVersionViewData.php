<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/** One saved text of a page, read without its entity (App\Repository\StaticPageVersionRepository). */
final readonly class StaticPageVersionViewData
{
    public function __construct(
        public string $page,
        public int $number,
        public string $markdown,
        public string $content,
        public DateTimeImmutable $savedAt,
        /** Null when nobody is known: an account that is gone, or a text of the old website. */
        public ?string $authorName,
    ) {
    }

    /** Kept from before the page's first save here, or changed in the database: there is no Markdown. */
    public function isOldText(): bool
    {
        return $this->markdown === '' && $this->content !== '';
    }
}
