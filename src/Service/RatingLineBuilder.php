<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RatingLineViewData;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The geometry of a team's rating line: one step per rated match, in played
 * order, against the start rating as the base line. Pure arithmetic, so the
 * template only draws coordinates and the rules are unit-tested.
 *
 * The plot leaves room on the right for the labels ("↑ +60", "1260 now",
 * "1200 start") and at the bottom for the low label; the dates of the first
 * and last match go below the SVG as HTML (time_tag). The
 * vertical span is at least MIN_SPAN points, so a change of ±3 stays a small
 * step instead of filling the whole height.
 */
final readonly class RatingLineBuilder
{
    /** Smallest vertical span in rating points. */
    public const int MIN_SPAN = 100;

    /**
     * The sizes of the line, smallest first. The box shows the largest that
     * fits and never enlarges it (components/_rating-line.scss), so the
     * 14-unit labels stay near 14 px on every screen.
     *
     * @var list<array{width: int, height: int}>
     */
    public const array SIZES = [
        ['width' => 240, 'height' => 170],
        ['width' => 320, 'height' => 190],
        ['width' => 480, 'height' => 210],
        ['width' => 640, 'height' => 230],
    ];

    private const float LEFT = 8.0;
    private const float LABEL_ROOM = 92.0;
    private const float TOP = 30.0;
    private const float BOTTOM_ROOM = 28.0;
    /** Text baseline offsets and the minimum gap between two label lines. */
    private const float LABEL_GAP = 18.0;

    /**
     * The same line in every size of SIZES, smallest first.
     *
     * @param list<array{date: DateTimeImmutable, rating: int}> $steps the rating after each rated match, in played order
     *
     * @return list<RatingLineViewData>
     */
    public function buildSizes(int $start, array $steps): array
    {
        return array_map(
            fn (array $size): RatingLineViewData => $this->build($start, $steps, $size['width'], $size['height']),
            self::SIZES,
        );
    }

    /**
     * @param int $start the rating before the first match (the base line)
     * @param list<array{date: DateTimeImmutable, rating: int}> $steps the rating after each rated match, in played order
     */
    public function build(int $start, array $steps, int $width, int $height): RatingLineViewData
    {
        if ($steps === []) {
            throw new InvalidArgumentException('A rating line needs at least one rated match.');
        }
        if ($width <= self::LABEL_ROOM + self::LEFT || $height <= self::TOP + self::BOTTOM_ROOM) {
            throw new InvalidArgumentException(sprintf('A rating line of %d×%d leaves no room to plot.', $width, $height));
        }

        $ratings = array_map(static fn (array $step): int => $step['rating'], $steps);
        $lowest = min($start, ...$ratings);
        $highest = max($start, ...$ratings);

        $lo = (float) $lowest;
        $hi = (float) $highest;
        if ($hi - $lo < self::MIN_SPAN) {
            $pad = (self::MIN_SPAN - ($hi - $lo)) / 2;
            $lo -= $pad;
            $hi += $pad;
        }

        $left = self::LEFT;
        $right = $width - self::LABEL_ROOM;
        $top = self::TOP;
        $bottom = $height - self::BOTTOM_ROOM;
        $count = count($steps);

        $x = static fn (int $index): float => round($left + $index * ($right - $left) / $count, 1);
        $y = static fn (int $rating): float => round($top + ($hi - $rating) / ($hi - $lo) * ($bottom - $top), 1);

        $points = [['x' => $x(0), 'y' => $y($start)]];
        foreach ($ratings as $index => $rating) {
            $points[] = ['x' => $x($index + 1), 'y' => $y($rating)];
        }

        $baseY = $y($start);
        $last = $ratings[$count - 1];
        $now = ['x' => $x($count), 'y' => $y($last), 'rating' => $last];

        // The low gets its own label only when it dips below the start and is
        // not the last point (that one is labelled "now" already).
        $low = null;
        $lowIndex = array_search(min($ratings), $ratings, true);
        if ($ratings[$lowIndex] < $start && $lowIndex !== $count - 1) {
            $low = [
                'x' => $x($lowIndex + 1),
                'y' => $y($ratings[$lowIndex]),
                'rating' => $ratings[$lowIndex],
                'date' => $steps[$lowIndex]['date'],
            ];
        }

        // The labels on the right: the difference above the end point, "now"
        // beside it, "start" beside the base line, unless that would overlap
        // the other two; then it moves just past them.
        $diffLabelY = round($now['y'] - 12, 1);
        $nowLabelY = round($now['y'] + 6, 1);
        $startLabelY = round($baseY + 5, 1);
        if (abs($startLabelY - $nowLabelY) < self::LABEL_GAP || abs($startLabelY - $diffLabelY) < self::LABEL_GAP) {
            $startLabelY = $baseY >= $now['y'] || $diffLabelY - self::LABEL_GAP < 12
                ? round($nowLabelY + self::LABEL_GAP, 1)
                : round($diffLabelY - self::LABEL_GAP, 1);
        }

        $line = implode(' ', array_map(static fn (array $point): string => sprintf('%.1F,%.1F', $point['x'], $point['y']), $points));
        $areaPath = sprintf('M%.1F,%.1F L%s L%.1F,%.1F Z', $points[0]['x'], $baseY, $line, $now['x'], $baseY);

        return new RatingLineViewData(
            width: $width,
            height: $height,
            start: $start,
            baseY: $baseY,
            left: $left,
            right: $right,
            points: $points,
            now: $now,
            diff: $last - $start,
            low: $low,
            lowest: $lowest,
            highest: $highest,
            firstDate: $steps[0]['date'],
            lastDate: $steps[$count - 1]['date'],
            labelX: $right + 10,
            diffLabelY: $diffLabelY,
            nowLabelY: $nowLabelY,
            startLabelY: $startLabelY,
            areaPath: $areaPath,
        );
    }
}
