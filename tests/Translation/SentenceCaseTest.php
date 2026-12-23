<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\TestCase;

/** Headings and buttons are written like sentences: "Delete message", not "Delete Message". */
final class SentenceCaseTest extends TestCase
{
    /** Names of a page keep their capitals. */
    private const array NAMES = ['Server Tracker', 'Return to Home'];

    public function testHeadingsAndButtonsAreWrittenLikeSentences(): void
    {
        $texts = json_decode((string) file_get_contents(__DIR__ . '/../../translations/messages+intl-icu.en.json'), true, flags: JSON_THROW_ON_ERROR);

        $wrong = array_filter(
            $texts,
            static fn(string $text, string $key): bool => preg_match('/\.(action|title)\./', $key) === 1
                && preg_match('/[a-z,] [A-Z][a-z]/', $text) === 1
                && !in_array($text, self::NAMES, true),
            ARRAY_FILTER_USE_BOTH,
        );

        self::assertSame([], $wrong);
    }
}
