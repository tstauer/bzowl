<?php

declare(strict_types=1);

namespace App\Dto;

/** A link to a page the league writes itself, in the footer of every page. */
final readonly class StaticPageLinkViewData
{
    public function __construct(
        public string $address,
        public string $title,
        public bool $hasText,
    ) {
    }
}
