<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The PHP extensions the app cannot run without are named in composer.json,
 * so composer install stops on a server that lacks one, instead of a page
 * failing later.
 */
final class ComposerPlatformTest extends TestCase
{
    public function testIntlIsRequired(): void
    {
        // Transliterator (the searches), Collator (the player list's order)
        // and the ICU messages of every translation: no polyfill has all three.
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('ext-intl', $composer['require']);
    }
}
