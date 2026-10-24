<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\RatingLineViewData;
use App\Service\RatingLineBuilder;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RatingLineBuilderTest extends TestCase
{
    /** @return list<array{date: DateTimeImmutable, rating: int}> */
    private static function steps(int ...$ratings): array
    {
        $steps = [];
        foreach ($ratings as $index => $rating) {
            $steps[] = ['date' => new DateTimeImmutable('2026-07-04 19:00 UTC')->modify('+' . (7 * $index) . ' days'), 'rating' => $rating];
        }

        return $steps;
    }

    private function build(int ...$ratings): RatingLineViewData
    {
        return new RatingLineBuilder()->build(1200, self::steps(...$ratings), 640, 230);
    }

    public function testTheFirstPointIsTheStartOnTheBaseLine(): void
    {
        $line = $this->build(1188, 1176, 1190, 1260);

        self::assertSame(1200, $line->start);
        self::assertSame($line->baseY, $line->points[0]['y']);
        self::assertSame($line->left, $line->points[0]['x']);
        self::assertSame(4, $line->steps());
        self::assertSame('0 0 640 230', $line->viewBox());
    }

    public function testEndPointAndDifference(): void
    {
        $line = $this->build(1188, 1176, 1190, 1260);

        self::assertSame(1260, $line->now['rating']);
        self::assertSame(60, $line->diff);
        self::assertSame('up', $line->direction());
        self::assertSame($line->right, $line->now['x']);
        // Higher ratings sit higher: smaller y.
        self::assertLessThan($line->baseY, $line->now['y']);
    }

    public function testLowIsLabelledWhenItDipsBelowTheStart(): void
    {
        $line = $this->build(1188, 1176, 1190, 1260);

        self::assertNotNull($line->low);
        self::assertSame(1176, $line->low['rating']);
        self::assertSame($line->points[2]['x'], $line->low['x']);
        self::assertEquals(new DateTimeImmutable('2026-07-11 19:00 UTC'), $line->low['date']);
        self::assertGreaterThan($line->baseY, $line->low['y']);
        self::assertSame(1176, $line->lowest);
        self::assertSame(1260, $line->highest);
    }

    public function testNoLowLabelWhenTheLineNeverDipsOrEndsAtTheLow(): void
    {
        self::assertNull($this->build(1210, 1230, 1250)->low);
        // The last point is the low: its "now" label says it already.
        $falling = $this->build(1190, 1180, 1150);
        self::assertNull($falling->low);
        self::assertSame(-50, $falling->diff);
        self::assertSame('down', $falling->direction());
    }

    public function testSpanIsAtLeastOneHundredPointsForSmallChanges(): void
    {
        $line = $this->build(1203, 1197, 1201);

        // ±3 points: the steps stay close to the base line instead of filling
        // the plot. 100 points span the plot height (230 − 30 − 28 = 172).
        $pixelsPerPoint = 172 / RatingLineBuilder::MIN_SPAN;
        foreach ([1203, 1197, 1201] as $index => $rating) {
            self::assertEqualsWithDelta(
                $line->baseY - ($rating - 1200) * $pixelsPerPoint,
                $line->points[$index + 1]['y'],
                0.11,
            );
        }
        self::assertSame(1, $line->diff);
    }

    public function testLargeSpansUseTheWholePlotHeight(): void
    {
        $line = $this->build(1300, 1100);
        $ys = array_column($line->points, 'y');

        self::assertSame(30.0, min($ys));
        self::assertSame(202.0, max($ys));
    }

    /** @return iterable<string, array{list<int>, int, int}> */
    public static function provideShapes(): iterable
    {
        yield 'rising, narrow' => [[1210, 1260, 1340], 320, 190];
        yield 'falling, wide' => [[1150, 1080, 1010], 640, 230];
        yield 'falling, small' => [[1150, 1080, 1010], 240, 170];
        yield 'rising, medium' => [[1210, 1260, 1340], 480, 210];
        yield 'flat' => [[1200, 1200], 320, 190];
        yield 'long history' => [array_map(static fn (int $i): int => 1200 + (int) round(80 * sin($i / 5)), range(1, 120)), 640, 230];
        yield 'long history, small' => [array_map(static fn (int $i): int => 1200 + (int) round(80 * sin($i / 5)), range(1, 120)), 240, 170];
    }

    /** @param list<int> $ratings */
    #[DataProvider('provideShapes')]
    public function testEverythingStaysInsideTheViewBox(array $ratings, int $width, int $height): void
    {
        $line = new RatingLineBuilder()->build(1200, self::steps(...$ratings), $width, $height);

        foreach ([...$line->points, $line->now] as $point) {
            self::assertGreaterThanOrEqual(0, $point['x']);
            self::assertLessThanOrEqual($width, $point['x']);
            self::assertGreaterThanOrEqual(0, $point['y']);
            self::assertLessThanOrEqual($height, $point['y']);
        }
        foreach ([$line->diffLabelY, $line->nowLabelY, $line->startLabelY] as $labelY) {
            self::assertGreaterThan(0, $labelY);
            self::assertLessThanOrEqual($height, $labelY);
        }
        self::assertLessThan($width, $line->labelX);
        self::assertSame(count($ratings) + 1, count($line->points));
        self::assertStringStartsWith(sprintf('M%.1F,%.1F L', $line->left, $line->baseY), $line->areaPath);
        self::assertStringEndsWith(' Z', $line->areaPath);
    }

    public function testBuildSizesGivesOneLinePerSizeSmallestFirst(): void
    {
        $lines = new RatingLineBuilder()->buildSizes(1200, self::steps(1180, 1150, 1230));

        self::assertSame([240, 320, 480, 640], array_map(static fn (RatingLineViewData $l): int => $l->width, $lines));
        self::assertSame([170, 190, 210, 230], array_map(static fn (RatingLineViewData $l): int => $l->height, $lines));
        foreach ($lines as $line) {
            self::assertSame(1150, $line->lowest);
            self::assertSame(30, $line->diff);
        }
    }

    public function testDotsOnlyWhileAStepIsAtLeastTenUnitsWide(): void
    {
        $builder = new RatingLineBuilder();
        $forty = self::steps(...array_fill(0, 40, 1210));

        // 140 units of plot in the smallest size: 8 steps of 17.5, 40 of 3.5.
        self::assertTrue($builder->build(1200, self::steps(...array_fill(0, 8, 1210)), 240, 170)->dots());
        self::assertFalse($builder->build(1200, $forty, 240, 170)->dots());
        // 540 units in the widest: 40 steps of 13.5.
        self::assertTrue($builder->build(1200, $forty, 640, 230)->dots());
    }

    public function testStartLabelMovesAwayFromTheNowLabel(): void
    {
        // Ends at the start: "1200 now" and "1200 start" would share a line.
        $line = $this->build(1150, 1200);

        self::assertGreaterThanOrEqual(18, abs($line->startLabelY - $line->nowLabelY));
        self::assertGreaterThanOrEqual(18, abs($line->startLabelY - $line->diffLabelY));
    }

    public function testDatesAreThoseOfTheFirstAndLastStep(): void
    {
        $line = $this->build(1210, 1220, 1230);

        self::assertEquals(new DateTimeImmutable('2026-07-04 19:00 UTC'), $line->firstDate);
        self::assertEquals(new DateTimeImmutable('2026-07-18 19:00 UTC'), $line->lastDate);
    }

    public function testNeedsAtLeastOneStep(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RatingLineBuilder()->build(1200, [], 640, 230);
    }
}
