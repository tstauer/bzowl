<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Cancel leads back and is no second button beside the main action
 * (docs/design/daylight.md "One main action per view").
 */
final class CancelLinkTemplateTest extends TestCase
{
    public function testEveryCancelIsAQuietLink(): void
    {
        $root = dirname(__DIR__, 2) . '/templates';
        $links = 0;
        $where = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            preg_match_all("/<(\\w+)(?:(?!<\\w).)*?'common\\.action\\.cancel'/s", (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);
            foreach ($matches as [$element, $tag]) {
                ++$links;
                if ($tag !== 'a' || !str_contains($element, 'class="btn btn--quiet"')) {
                    $where[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        self::assertGreaterThan(15, $links, 'the pattern finds them');
        self::assertSame([], $where);
    }
}
