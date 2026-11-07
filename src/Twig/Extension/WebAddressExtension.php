<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Service\WebAddressSplitter;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * {% for part in message.content|web_address_parts %}: text a person wrote,
 * split into plain parts and web addresses; templates/components/user_text.html.twig
 * renders them, and Twig escapes every part.
 */
final class WebAddressExtension extends AbstractExtension
{
    public function __construct(
        private readonly WebAddressSplitter $splitter,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('web_address_parts', $this->splitter->split(...)),
        ];
    }
}
