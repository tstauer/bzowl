<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * The geometry of one rating line (App\Service\RatingLineBuilder): every
 * coordinate in viewBox units, ready for templates/pages/home/_rating_line.html.twig,
 * which only draws. One step per rated match, in played order; the first
 * point is the start rating, before the first match.
 */
final readonly class RatingLineViewData
{
    /**
     * Dots only while they stay apart: a dot of radius 3 with its outline is
     * 7.5 units across, so on a narrower step they would touch, and a long
     * history then reads as a line.
     */
    public const float MIN_DOT_STEP = 8.0;

    /**
     * @param list<array{x: float, y: float}> $points the start, then one point per rated match
     * @param array{x: float, y: float, rating: int} $now the last point
     * @param array{x: float, y: float, rating: int, date: DateTimeImmutable, labelX: float, anchor: string}|null $low the lowest step below the start, with where its number stands; null when there is none or it is the last point
     * @param string $areaPath the closed shape between the line and the start line (SVG path data)
     */
    public function __construct(
        public int $width,
        public int $height,
        public int $start,
        public float $baseY,
        public float $left,
        public float $right,
        public array $points,
        public array $now,
        public int $diff,
        public ?array $low,
        public int $lowest,
        public int $highest,
        public DateTimeImmutable $firstDate,
        public DateTimeImmutable $lastDate,
        public float $labelX,
        public float $diffLabelY,
        public float $nowLabelY,
        /** Where "1200" and "start" end, left of the line. */
        public float $startLabelX,
        public string $areaPath,
    ) {
    }

    public function viewBox(): string
    {
        return sprintf('0 0 %d %d', $this->width, $this->height);
    }

    /** Number of rated matches (the start point is not a match). */
    public function steps(): int
    {
        return count($this->points) - 1;
    }

    public function dots(): bool
    {
        return ($this->right - $this->left) / $this->steps() >= self::MIN_DOT_STEP;
    }

    /** "up", "down", or "zero": the colour and arrow of the difference. */
    public function direction(): string
    {
        return $this->diff > 0 ? 'up' : ($this->diff < 0 ? 'down' : 'zero');
    }
}
