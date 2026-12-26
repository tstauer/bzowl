<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * Won, drawn, and lost of one team, counted over official matches between
 * exactly two league teams: the ones that move the rating. For a player, over
 * every official match of two sides. Everything else is listed as not counted,
 * so the numbers explain themselves.
 */
final readonly class TeamRecordViewData
{
    /** The longest "Not counted" list shown; older ones only count in $notCountedTotal. */
    public const int NOT_COUNTED_SHOWN = 3;

    /**
     * @param list<array{matchId: int, date: DateTimeImmutable, teamCount: int, fun: bool, against: string|null}> $notCounted newest played first, at most NOT_COUNTED_SHOWN; against names the other side of two
     */
    public function __construct(
        public int $won,
        public int $drawn,
        public int $lost,
        public array $notCounted,
        public int $notCountedTotal,
    ) {
    }

    /** The matches that count: won + drawn + lost. */
    public function counted(): int
    {
        return $this->won + $this->drawn + $this->lost;
    }

    /**
     * The slices of the record pie, won, drawn, and lost, clockwise from
     * 12 o'clock on a circle of length 100 (SVG pathLength="100"). Outcomes
     * without matches have no slice; nothing counted, no slices.
     *
     * Starts and ends come from running totals rounded to two places, so the
     * last slice always ends at exactly 100. The gap after each dash is 100,
     * so the dash pattern never wraps round to the start; a whole circle has
     * none, so no seam shows at 12 o'clock. The angle turns the separator
     * line, drawn from the centre straight up, to the slice's start.
     *
     * @return list<array{outcome: string, count: int, offset: float, share: float, gap: int, angle: float}>
     */
    public function slices(): array
    {
        $total = $this->counted();
        if ($total === 0) {
            return [];
        }

        $slices = [];
        $before = 0;
        foreach ([TeamMatchRowViewData::OUTCOME_WON => $this->won, TeamMatchRowViewData::OUTCOME_DRAWN => $this->drawn, TeamMatchRowViewData::OUTCOME_LOST => $this->lost] as $outcome => $count) {
            if ($count === 0) {
                continue;
            }
            $offset = round(100 * $before / $total, 2);
            $before += $count;
            $share = round(round(100 * $before / $total, 2) - $offset, 2);
            $slices[] = [
                'outcome' => $outcome,
                'count' => $count,
                'offset' => $offset,
                'share' => $share,
                'gap' => $share >= 100.0 ? 0 : 100,
                'angle' => round($offset * 3.6, 2),
            ];
        }

        return $slices;
    }

    /**
     * The part of the counted matches an outcome ("won", "drawn", "lost")
     * makes up, from 0 to 1. The template formats it as a percent (ICU), so
     * every shown share is rounded the same way.
     */
    public function fraction(string $outcome): float
    {
        $total = $this->counted();
        if ($total === 0) {
            return 0.0;
        }

        return match ($outcome) {
            TeamMatchRowViewData::OUTCOME_WON => $this->won,
            TeamMatchRowViewData::OUTCOME_DRAWN => $this->drawn,
            TeamMatchRowViewData::OUTCOME_LOST => $this->lost,
            default => throw new \InvalidArgumentException(sprintf('"%s" is not won, drawn, or lost.', $outcome)),
        } / $total;
    }
}
