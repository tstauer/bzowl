<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/** The text another admin saved in the meantime (App\Service\StaticPagesService::conflict()). */
final readonly class StaticPageConflictViewData
{
    /**
     * @param list<string> $newLines
     * @param list<string> $goneLines
     */
    public function __construct(
        public int $number,
        public ?string $authorName,
        public DateTimeImmutable $savedAt,
        public string $markdown,
        /** False when the admin opened a text without Markdown: there is nothing to compare with. */
        public bool $isCompared,
        public array $newLines,
        public array $goneLines,
    ) {
    }
}
