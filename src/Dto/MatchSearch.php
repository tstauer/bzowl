<?php

declare(strict_types=1);

namespace App\Dto;

use App\Service\NameFolding;
use DateTimeImmutable;
use DateTimeZone;

/**
 * What the match list is searched for (design/daylight README "Matches: the
 * search"): a team, a second team it played against, and when. Every part is
 * optional; a second team alone is the team.
 */
final readonly class MatchSearch
{
    public const string LAST_12_MONTHS = 'last-12-months';

    public string $team;
    public string $against;
    /** "", "last-12-months", a year ("2013") or a month ("2013-01", as the old website's links wrote it) */
    public string $when;

    public function __construct(string $team = '', string $against = '', string $when = '')
    {
        $team = self::text($team);
        $against = self::text($against);
        [$this->team, $this->against] = $team === '' ? [$against, ''] : [$team, $against];
        $this->when = $when === self::LAST_12_MONTHS || preg_match('/^\d{4}(-(0[1-9]|1[0-2]))?$/D', $when) === 1 ? $when : '';
    }

    /** Without anything asked, the page is the whole list. */
    public function isActive(): bool
    {
        return $this->team !== '' || $this->when !== '';
    }

    public function teamMatches(string $name): bool
    {
        return $this->team !== '' && NameFolding::contains($name, $this->team);
    }

    public function againstMatches(string $name): bool
    {
        return $this->against !== '' && NameFolding::contains($name, $this->against);
    }

    public function year(): ?int
    {
        return strlen($this->when) === 4 ? (int) $this->when : null;
    }

    /** The first moment of the month asked for, in UTC. */
    public function month(): ?DateTimeImmutable
    {
        return strlen($this->when) === 7 ? new DateTimeImmutable($this->when . '-01', new DateTimeZone('UTC')) : null;
    }

    /** "January 2013", for the heading and the choice in When. */
    public function monthName(): ?string
    {
        return $this->month()?->format('F Y');
    }

    /**
     * A year's months up to the one of now, for links to each.
     *
     * @return list<array{when: string, short: string, name: string}>
     */
    public function months(DateTimeImmutable $now): array
    {
        $year = $this->year();
        if ($year === null) {
            return [];
        }
        $utc = new DateTimeZone('UTC');
        $today = $now->setTimezone($utc);
        $last = (int) $today->format('Y') === $year ? (int) $today->format('n') : 12;

        return array_map(static function (int $number) use ($year, $utc): array {
            $month = new DateTimeImmutable(sprintf('%d-%02d-01', $year, $number), $utc);

            return ['when' => $month->format('Y-m'), 'short' => $month->format('M'), 'name' => $month->format('F Y')];
        }, range(1, $last));
    }

    /**
     * From when and until when (excluded) the matches were played; null where
     * open. Years and months are counted in UTC, as the list writes its times.
     *
     * @return array{?DateTimeImmutable, ?DateTimeImmutable}
     */
    public function period(DateTimeImmutable $now): array
    {
        $utc = new DateTimeZone('UTC');
        $year = $this->year();
        $month = $this->month();

        return match (true) {
            $this->when === self::LAST_12_MONTHS => [$now->setTimezone($utc)->modify('-12 months'), null],
            $year !== null => [new DateTimeImmutable("$year-01-01", $utc), new DateTimeImmutable(($year + 1) . '-01-01', $utc)],
            $month !== null => [$month, $month->modify('+1 month')],
            default => [null, null],
        };
    }

    /** @return array<string, string> for links to the same search */
    public function parameters(): array
    {
        return array_filter(
            ['team' => $this->team, 'against' => $this->against, 'when' => $this->when],
            static fn(string $value): bool => $value !== '',
        );
    }

    private static function text(string $text): string
    {
        return mb_check_encoding($text, 'UTF-8') ? trim($text) : '';
    }
}
