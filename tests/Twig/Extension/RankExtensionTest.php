<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Twig\Extension\RankExtension;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each rank image is its file's SVG written into the page without its title,
 * so nothing is loaded that could fail and the theme fills its path
 * (design/daylight/README.md "Rank image written into the page"). A missing
 * file fails loudly, never as an empty place.
 */
final class RankExtensionTest extends TestCase
{
    private const DIRECTORY = __DIR__ . '/../../../assets/images/ranks';

    /**
     * @return iterable<string, array{int}>
     */
    public static function steps(): iterable
    {
        foreach (range(700, 1900, 100) as $step) {
            yield (string) $step => [$step];
        }
    }

    #[DataProvider('steps')]
    public function testEveryStepIsItsFileWithoutTheTitle(int $step): void
    {
        $file = (string) file_get_contents(self::DIRECTORY . '/' . $step . '.svg');
        $svg = (new RankExtension(self::DIRECTORY))->rankSvg($step);

        self::assertStringStartsWith('<svg', $svg);
        self::assertStringContainsString('<path', $svg);
        self::assertStringNotContainsString('<title', $svg);
        self::assertSame((string) preg_replace('#<title\b[^>]*>.*?</title>#s', '', trim($file)), $svg);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notASteps(): iterable
    {
        yield 'below the first' => [600];
        yield 'between two' => [750];
        yield 'above the last' => [2000];
        yield 'a path' => ['../x'];
        yield 'a numeric string' => ['1200'];
    }

    #[DataProvider('notASteps')]
    public function testAnythingElseIsRefused(mixed $step): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new RankExtension(self::DIRECTORY))->rankSvg($step);
    }

    /** The scale lives in one place: the legend lists it, a rating picks its step from it. */
    public function testTheStepsAndTheStepOfARating(): void
    {
        $extension = new RankExtension(self::DIRECTORY);

        self::assertSame(range(700, 1900, 100), $extension->rankSteps());
        self::assertSame(
            [700, 700, 800, 1200, 1200, 1900, 1900],
            array_map($extension->rankStep(...), [0, 799, 800, 1200, 1299, 1900, 2400]),
        );
    }

    public function testAMissingFileFailsLoudly(): void
    {
        $this->expectException(RuntimeException::class);

        (new RankExtension(sys_get_temp_dir() . '/no-rank-images-' . bin2hex(random_bytes(4))))->rankSvg(1200);
    }

    public function testTheFolderHoldsExactlyTheThirteenSafeImages(): void
    {
        $files = array_map('basename', glob(self::DIRECTORY . '/*.svg') ?: []);
        sort($files);
        $expected = array_map(static fn (int $step): string => $step . '.svg', range(700, 1900, 100));
        sort($expected);
        self::assertSame($expected, $files);

        foreach ($files as $name) {
            $svg = (string) file_get_contents(self::DIRECTORY . '/' . $name);
            self::assertStringStartsWith('<svg', $svg, $name);
            self::assertStringNotContainsString('id=', $svg, $name);
            self::assertDoesNotMatchRegularExpression('#<script|\son\w+=#i', $svg, $name);
        }
    }
}
