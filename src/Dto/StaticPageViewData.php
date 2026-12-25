<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\FixedPageEnum;
use App\Service\StaticPagesService;

/** A page the league writes itself, as visitors see it (App\Service\StaticPagesService). */
final readonly class StaticPageViewData
{
    public function __construct(
        /** As stored, such as "/Rules/"; "/" for the home page. */
        public string $address,
        public string $title,
        /** HTML, '' for a page without a text. */
        public string $content,
    ) {
    }

    public function isHome(): bool
    {
        return $this->address === StaticPagesService::HOME;
    }

    /** "Rules" and "FAQ" keep their address and cannot be deleted. */
    public function isFixed(): bool
    {
        return FixedPageEnum::tryFromAddress($this->address) !== null;
    }
}
