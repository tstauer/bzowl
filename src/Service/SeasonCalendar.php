<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;

/**
 * Which seasons the league has: from the season of its first match up to the
 * current one. Seasons outside that range would be empty pages without end,
 * so they do not exist.
 *
 * Pure on purpose: callers pass the first match and the current time, which
 * keeps the rules testable without a database or a clock.
 */
final readonly class SeasonCalendar
{
    public function current(DateTimeImmutable $now): Season
    {
        return Season::containing($now);
    }

    /**
     * @return list<Season> newest first; a league without matches still has its current season
     */
    public function seasonsSince(?DateTimeImmutable $firstMatchAt, DateTimeImmutable $now): array
    {
        $current = $this->current($now);
        $first = $firstMatchAt !== null ? Season::containing($firstMatchAt) : $current;

        $seasons = [];
        for ($season = $current; !$season->isBefore($first); $season = $season->previous()) {
            $seasons[] = $season;
        }

        return $seasons;
    }

    public function isAvailable(Season $season, ?DateTimeImmutable $firstMatchAt, DateTimeImmutable $now): bool
    {
        $current = $this->current($now);
        $first = $firstMatchAt !== null ? Season::containing($firstMatchAt) : $current;

        return !$season->isBefore($first) && !$current->isBefore($season);
    }
}
