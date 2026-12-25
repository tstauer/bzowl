<?php

declare(strict_types=1);

namespace App\Dto;

/** What the edit page of a text starts from (App\Service\StaticPagesService::findForEdit()). */
final readonly class StaticPageEditViewData
{
    public function __construct(
        /** '' for an old text: it has no Markdown. */
        public string $markdown,
        /** The HTML visitors see. */
        public string $content,
        /** The latest version, 0 before the first save. The form sends it back. */
        public int $number,
        /** Written on the old website, or changed in the database since the last save. */
        public bool $isOldText,
    ) {
    }
}
