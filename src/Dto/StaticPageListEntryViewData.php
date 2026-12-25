<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\FixedPageEnum;
use App\Service\StaticPagesService;
use DateTimeImmutable;

/** A row of the overview of pages (App\Service\StaticPagesService::list()). */
final readonly class StaticPageListEntryViewData
{
    public function __construct(
        public string $address,
        public string $title,
        public bool $hasText,
        public bool $isOldText,
        public ?DateTimeImmutable $lastChange,
        /** Null when nobody is known. */
        public ?string $authorName,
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
