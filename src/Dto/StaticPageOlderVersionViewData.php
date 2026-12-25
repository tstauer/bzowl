<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/** A line of "Older versions" on the edit page, without its text (App\Service\StaticPagesService::olderVersions()). */
final readonly class StaticPageOlderVersionViewData
{
    public function __construct(
        public int $number,
        public DateTimeImmutable $savedAt,
        /** Null when nobody is known. */
        public ?string $authorName,
        /** As StaticPageVersionViewData::isOldText(): it can only be read. */
        public bool $isOldText,
    ) {
    }
}
