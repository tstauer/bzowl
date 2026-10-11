<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;

/**
 * League rules the match API tells a game server. Wired from container
 * parameters (see config/services.yaml), so a league can set them without
 * touching code.
 *
 * The rules live on the website and nowhere else: a game server asks for them
 * with every lineup check, so a server with an old setting cannot report
 * matches the league does not accept.
 */
final readonly class MatchApiRules
{
    /**
     * @param int $minDurationSeconds  15 minutes, the shortest duration a referee can enter.
     *                                 Shorter matches would bring many 0:0 results, because
     *                                 not enough happened to score. Official and fun alike.
     * @param int $lateReportSeconds   A game server reports right after the match. A report
     *                                 a day later is suspicious, so the teams are told.
     * @param int $maxReportAgeSeconds A report a week later points to a fault. It is refused:
     *                                 it would rewrite a rating history everyone relies on.
     */
    public function __construct(
        public int $minDurationSeconds = 900,
        public int $lateReportSeconds = 86400,
        public int $maxReportAgeSeconds = 604800,
    ) {
    }

    public function isLate(DateTimeImmutable $endedAt, DateTimeImmutable $receivedAt): bool
    {
        return $this->age($endedAt, $receivedAt) > $this->lateReportSeconds;
    }

    public function isTooOld(DateTimeImmutable $endedAt, DateTimeImmutable $receivedAt): bool
    {
        return $this->age($endedAt, $receivedAt) > $this->maxReportAgeSeconds;
    }

    /**
     * The limit for the sentences that tell people about it.
     */
    public function maxReportAgeInWords(): string
    {
        return $this->maxReportAgeSeconds % 86400 === 0
            ? sprintf('%d days', intdiv($this->maxReportAgeSeconds, 86400))
            : sprintf('%d hours', intdiv($this->maxReportAgeSeconds, 3600));
    }

    /**
     * The rules as the lineup answer carries them.
     *
     * @return array{min_duration_seconds: int, max_report_age_seconds: int}
     */
    public function toArray(): array
    {
        return [
            'min_duration_seconds' => $this->minDurationSeconds,
            // So a game server knows when to drop a report it could not send.
            'max_report_age_seconds' => $this->maxReportAgeSeconds,
        ];
    }

    // From the end of the match: a long match is not older than a short one.
    private function age(DateTimeImmutable $endedAt, DateTimeImmutable $receivedAt): int
    {
        return $receivedAt->getTimestamp() - $endedAt->getTimestamp();
    }
}
