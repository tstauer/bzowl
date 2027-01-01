<?php

declare(strict_types=1);

namespace App\Service;

use Parsedown;

/**
 * Markdown to HTML. A column aligned with "|---:|" gets the align attribute:
 * the sanitizer removes the style Parsedown writes, and every other style too.
 */
final class MarkdownParser extends Parsedown
{
    /** @param array<string, mixed> $Element */
    protected function element(array $Element): string
    {
        if (preg_match('/^text-align: (left|center|right);$/', $Element['attributes']['style'] ?? '', $match) === 1) {
            unset($Element['attributes']['style']);
            $Element['attributes']['align'] = $match[1];
        }

        return parent::element($Element);
    }
}
