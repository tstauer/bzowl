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
        self::assertGreaterThan(0, $line->nowLabelY);
        self::assertLessThanOrEqual($height, $line->nowLabelY);
        self::assertLessThan($width, $line->labelX);
        self::assertGreaterThan(0, $line->startLabelX);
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

    public function testDotsOnlyWhileAStepIsAtLeastEightUnitsWide(): void
    {
        $builder = new RatingLineBuilder();

        // 116 units of plot in the smallest size: 14 steps of 8.3, 15 of 7.7.
        self::assertTrue($builder->build(1200, self::steps(...array_fill(0, 14, 1210)), 240, 170)->dots());
        self::assertFalse($builder->build(1200, self::steps(...array_fill(0, 15, 1210)), 240, 170)->dots());
    }

    /** A longer history is a plain line, like a price chart (design/daylight README "Team page: 64 rated matches"). */
    public function testDotsUpToTwentyFiveMatches(): void
    {
        $builder = new RatingLineBuilder();

        self::assertTrue($builder->build(1200, self::steps(...array_fill(0, 25, 1210)), 640, 230)->dots());
        self::assertFalse($builder->build(1200, self::steps(...array_fill(0, 26, 1210)), 640, 230)->dots());
    }

    /**
     * "1200 / start" stands left of where the line begins, in a room of 44
     * units; the right strip of 80 holds the change and "now"
     * (design/daylight README "Rating line: start on the left").
     */
    public function testTheStartLabelStandsLeftOfTheLine(): void
    {
        $line = new RatingLineBuilder()->build(1200, self::steps(1210, 1250), 320, 190);

        self::assertSame(44.0, $line->left);
        self::assertSame(240.0, $line->right);
        self::assertSame(250.0, $line->labelX);
        self::assertSame(38.0, $line->startLabelX);
    }

    /** The lowest number never reaches into the start's room: near the left end it starts at the line. */
    public function testTheLowestNumberNeverCoversStart(): void
    {
        $builder = new RatingLineBuilder();

        // The low is the first of twenty steps, 5.8 units from the line's start.
        $near = $builder->build(1200, self::steps(1100, ...array_fill(0, 19, 1250)), 240, 170);
        self::assertSame(['x' => 44.0, 'anchor' => 'start'], [
            'x' => $near->low['labelX'], 'anchor' => $near->low['anchor'],
        ]);

        // In the middle it is centred under its point.
        $middle = $builder->build(1200, self::steps(1250, 1100, 1250, 1260), 640, 230);
        self::assertSame('middle', $middle->low['anchor']);
        self::assertSame($middle->low['x'], $middle->low['labelX']);
        self::assertGreaterThanOrEqual($middle->left, $middle->low['labelX'] - 18);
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
