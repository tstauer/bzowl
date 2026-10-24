<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every table wrapper carries the scroll-region controller
 * (assets/controllers/scroll_region_controller.js), so a table that grows
 * wider than its box later becomes a named tab stop that scrolls with the
 * arrow keys, also when nobody thinks of it in a new template.
 */
final class TableWrapperControllerTest extends TestCase
{
    public function testEveryTableWrapperHasTheScrollRegionController(): void
    {
        $missing = [];
        $found = 0;
        $finder = (new Finder())->files()->in(\dirname(__DIR__, 2) . '/templates')->name('*.twig');
        foreach ($finder as $file) {
            preg_match_all('/<[a-z]+\b[^>]*>/i', $file->getContents(), $tags);
            foreach ($tags[0] as $tag) {
                $classes = preg_match('/\bclass="([^"]*)"/', $tag, $m) ? preg_split('/\s+/', trim($m[1])) : [];
                if (!\in_array('table-wrapper', $classes, true)) {
                    continue;
                }
                // The match list's wrapper is never a scroll box (overflow: visible
                // in pages/match.scss), so it has nothing to scroll by keyboard.
                if (\in_array('match-table-wrapper', $classes, true)) {
                    continue;
                }
                ++$found;
                $controllers = preg_match('/\bdata-controller="([^"]*)"/', $tag, $m) ? preg_split('/\s+/', trim($m[1])) : [];
                if (!\in_array('scroll-region', $controllers, true)) {
                    $missing[] = $file->getRelativePathname() . ': ' . $tag;
                }
            }
        }

        self::assertGreaterThan(10, $found, 'The scan finds the table wrappers.');
        self::assertSame([], $missing, 'A table wrapper without data-controller="scroll-region".');
    }

    /**
     * The controller names a wide table's scroll box after the table's
     * caption; without one the box would be an unnamed tab stop, and a
     * screen reader would read out the whole table on focus.
     */
    public function testEveryWrappedTableHasACaption(): void
    {
        $missing = [];
        $finder = (new Finder())->files()->in(\dirname(__DIR__, 2) . '/templates')->name('*.twig');
        foreach ($finder as $file) {
            $source = $file->getContents();
            preg_match_all('/<div\b[^>]*\bdata-controller="[^"]*\bscroll-region\b[^"]*"[^>]*>/', $source, $tags, \PREG_OFFSET_CAPTURE);
            foreach ($tags[0] as [$tag, $offset]) {
                // Up to the end of its table, or the include that renders one.
                $end = strpos($source, '</table>', $offset);
                $include = strpos($source, "include('components/team_ledger.html.twig'", $offset);
                $stop = min(array_filter([$end, $include !== false ? strpos($source, '}', $include) : false], static fn ($p) => $p !== false));
                $body = substr($source, $offset, $stop - $offset);
                if (!str_contains($body, '<caption') && !preg_match('/\bcaption:\s*\S/', $body)) {
                    $missing[] = $file->getRelativePathname() . ': ' . $tag;
                }
            }
        }

        self::assertSame([], $missing, 'A wrapped table without a caption.');
    }
}
