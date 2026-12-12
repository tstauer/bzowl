<?php

declare(strict_types=1);

namespace App\Service;

use DateInterval;
use DateTimeImmutable;

/**
 * How much playing a match counts as activity: one point per 15 minutes of
 * match time, whatever the match type. Teams and players share this rule, so
 * the two activity figures can never drift apart.
 */
final readonly class ActivityScore
{
    /** Minutes of match time per point; the team page names it. */
    public const int BASELINE_MINUTES = 15;

    /**
     * How far back "current" activity looks, for teams and players alike: long
     * enough to cover a quiet month, short enough that stopping shows soon.
     */
    public const string RECENT_WINDOW = 'P45D';

    /** The length of RECENT_WINDOW in days, for the sentence that explains the number. */
    public static function recentDays(): int
    {
        return (new DateInterval(self::RECENT_WINDOW))->d;
    }

    public function recentSince(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->sub(new DateInterval(self::RECENT_WINDOW));
    }

    /**
     * Whether a team counts as active, and so is ranked: it played in the
     * recent window or was founded in it. A match makes it active again.
     * Active and inactive are two of the three team states, see TeamStatusEnum.
     */
    public function isCurrent(?DateTimeImmutable $lastMatch, ?DateTimeImmutable $founded, DateTimeImmutable $now): bool
    {
        $since = $this->recentSince($now);

        return ($lastMatch !== null && $lastMatch > $since) || ($founded !== null && $founded > $since);
    }

    public function pointsFor(DateInterval $duration): float
    {
        // Measured from a fixed UTC moment: the hours of a match must count too,
        // and the result must not depend on today's date or daylight saving time.
        $start = new DateTimeImmutable('@0');
        $minutes = ($start->add($duration)->getTimestamp() - $start->getTimestamp()) / 60;

        return max(0.0, $minutes / self::BASELINE_MINUTES);
    }

    /**
     * @param iterable<DateInterval> $durations one entry per match played
     */
    public function totalFor(iterable $durations): float
    {
        $total = 0.0;
        foreach ($durations as $duration) {
            $total += $this->pointsFor($duration);
        }

        return $total;
    }
}
