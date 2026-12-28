<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\SeasonPeriodEnum;
use DateTimeImmutable;
use DateTimeZone;

/**
 * One season: a calendar quarter in league time (UTC).
 *
 * The range is half-open: a season starts at the first moment of its quarter
 * and ends at the first moment of the next one. That way the whole last day
 * of a quarter counts, and no match can fall between two seasons.
 */
final readonly class Season
{
    // Without 9999: its fall would end in a year of five digits.
    private const string SLUG_PATTERN = '/^(winter|spring|summer|fall)-(?!9999)(\d{4})$/D';

    public DateTimeImmutable $startsAt;
    public DateTimeImmutable $endsAt;

    public function __construct(
        public SeasonPeriodEnum $period,
        public int $year,
    ) {
        $this->startsAt = self::firstMomentOf($period->firstMonth(), $year);
        $this->endsAt = $period === SeasonPeriodEnum::FALL
            ? self::firstMomentOf(1, $year + 1)
            : self::firstMomentOf($period->firstMonth() + 3, $year);
    }

    public static function containing(DateTimeImmutable $moment): self
    {
        // League time is UTC, so a match late on 31 March in UTC stays in winter
        // even where the local clock already shows April.
        $utc = $moment->setTimezone(new DateTimeZone('UTC'));

        return new self(SeasonPeriodEnum::fromMonth((int) $utc->format('n')), (int) $utc->format('Y'));
    }

    public static function fromSlug(string $slug): ?self
    {
        if (preg_match(self::SLUG_PATTERN, $slug, $matches) !== 1) {
            return null;
        }

        return new self(SeasonPeriodEnum::from($matches[1]), (int) $matches[2]);
    }

    public function slug(): string
    {
        return sprintf('%s-%d', $this->period->value, $this->year);
    }

    public function contains(DateTimeImmutable $moment): bool
    {
        return $moment >= $this->startsAt && $moment < $this->endsAt;
    }

    public function previous(): self
    {
        return self::containing($this->startsAt->modify('-1 day'));
    }

    public function next(): self
    {
        return self::containing($this->endsAt);
    }

    public function equals(self $other): bool
    {
        return $this->period === $other->period && $this->year === $other->year;
    }

    public function isBefore(self $other): bool
    {
        return $this->startsAt < $other->startsAt;
    }

    private static function firstMomentOf(int $month, int $year): DateTimeImmutable
    {
        // Built in UTC explicitly, so a server running on local time cannot shift the boundaries.
        return new DateTimeImmutable(sprintf('%04d-%02d-01T00:00:00', $year, $month), new DateTimeZone('UTC'));
    }
}
