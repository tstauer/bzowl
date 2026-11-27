<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * ux_icon() writes its attributes as given: `ariaHidden` became an attribute
 * of that name, which HTML does not know. Icons need no aria-hidden at all
 * (UX Icons adds aria-hidden="true" to every icon without aria-label); where
 * a template sets it, it spells it 'aria-hidden'.
 */
final class IconAttributeTest extends TestCase
{
    public function testNoTemplatePassesACamelCaseAriaAttribute(): void
    {
        $found = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 2) . '/templates')->name('*.twig') as $file) {
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/ux_icon\(.*\baria[A-Z]\w*\s*:/', $line)) {
                    $found[] = sprintf('%s:%d', $file->getRelativePathname(), $number + 1);
                }
            }
        }

        self::assertSame([], $found);
    }
}
