<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * One kind of small button, at least 44 px high for a finger (Daylight,
 * "Buttons: one height, the size of the reference"). A second one, lower and
 * with other sides, stood in the list of servers and in two notices.
 */
final class SmallButtonTest extends TestCase
{
    public function testEverySmallButtonIsTheSame(): void
    {
        $small = 0;
        foreach (Finder::create()->files()->in(__DIR__ . '/../../templates')->name('*.twig') as $template) {
            $source = $template->getContents();
            self::assertDoesNotMatchRegularExpression('/\bbtn--sm\b/', $source, $template->getRelativePathname());
            $small += preg_match_all('/\bbtn--small\b/', $source);
        }

        self::assertGreaterThan(0, $small);
    }
}
