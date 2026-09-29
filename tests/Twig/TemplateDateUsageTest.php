<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Templates show dates only through time_tag(): it writes UTC with its zone, and the
 * browser converts it to the viewer's zone with the UTC time at hand. A date written
 * any other way ("2026-09-26 23:30", no zone) is read as local time by some players
 * and as UTC by others.
 *
 * The one exception is a machine-readable datetime attribute in UTC, e.g. for a
 * relative "active 1 min ago", which is the same in every zone.
 */
final class TemplateDateUsageTest extends TestCase
{
    private const string ALLOWED = "|date('c', 'UTC')";

    public function testTemplatesFormatDatesOnlyThroughTimeTag(): void
    {
        $offenders = [];
        $templates = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/templates'));

        foreach ($templates as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }

            foreach (file($file->getPathname()) as $index => $line) {
                $line = str_replace(self::ALLOWED, '', $line);
                if (preg_match('/\|\s*(date|format_datetime|format_date|format_time)\b/', $line) === 1) {
                    $offenders[] = sprintf('%s:%d: %s', $file->getFilename(), $index + 1, trim($line));
                }
            }
        }

        self::assertSame([], $offenders, 'Show dates with time_tag(value, style) instead.');
    }
}
