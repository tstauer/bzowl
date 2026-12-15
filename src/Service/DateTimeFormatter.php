<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DateStyleEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;

/**
 * Writes dates for people, day first ("Sat, 26 Sep 2026, 19:30 UTC").
 *
 * Web pages always get UTC: the HTML is then the same for every visitor (and can be
 * cached), and the browser converts it to the viewer's time zone
 * (assets/controllers/when_controller.js). Emails are written in the recipient's
 * time zone, because no browser converts them.
 *
 * Every clock time carries its zone as UTC±n ("UTC", "UTC+2", "UTC−4", "UTC+5:30"),
 * the same way assets/lib/local_time.js writes it. An offset cannot be misread the
 * way "CST" can (China, Cuba, or Central Standard Time). The minus is U+2212, like
 * the rating changes; screen readers read it as "minus".
 */
final readonly class DateTimeFormatter
{
    /**
     * @param string|null $timezone an IANA name such as "Europe/Berlin"; null, empty,
     *                              or unknown names fall back to UTC
     */
    public function format(DateTimeInterface $value, DateStyleEnum $style, ?string $timezone = null): string
    {
        if ($style === DateStyleEnum::AGO) {
            return $this->ago($value, new DateTimeImmutable());
        }
        if ($style === DateStyleEnum::AGE) {
            return $this->age($value, new DateTimeImmutable());
        }

        $local = DateTimeImmutable::createFromInterface($value)->setTimezone($this->zone($timezone));
        $text = $local->format($style->pattern());

        return $style->hasTime() ? $text . ' ' . $this->zoneLabel($local) : $text;
    }

    /**
     * How long ago, for "Last seen": "just now", "12 min ago", "3 h ago" the
     * same day, "yesterday", "3 days ago" up to a week, then the day. Days
     * are calendar days in UTC here; the browser counts them in the viewer's
     * zone (assets/lib/local_time.js, the same rules).
     */
    public function ago(DateTimeInterface $value, DateTimeImmutable $now): string
    {
        return $this->daysSince($value, $now) <= 7
            ? $this->age($value, $now)
            : $this->format($value, DateStyleEnum::SHORT);
    }

    /**
     * ago() that stays an age after a week, for beside the date itself: days
     * below 60, then months, from 365 days on years.
     */
    public function age(DateTimeInterface $value, DateTimeImmutable $now): string
    {
        // A time ahead, as when an invitation expires, takes the same steps: "in 5 days".
        $ahead = $value->getTimestamp() > $now->getTimestamp();
        $minutes = intdiv(abs($now->getTimestamp() - $value->getTimestamp()), 60);
        if ($minutes < 1) {
            return 'just now';
        }

        $days = $this->daysSince($value, $now);
        if ($minutes >= 60 && $days === 1) {
            return $ahead ? 'tomorrow' : 'yesterday';
        }
        $years = (int) round($days / 365);
        $span = match (true) {
            $minutes < 60 => sprintf('%d min', $minutes),
            $days === 0 => sprintf('%d h', intdiv($minutes, 60)),
            $days < 60 => sprintf('%d days', $days),
            $days < 365 => sprintf('%d months', (int) round($days / 30.4)),
            default => sprintf($years === 1 ? '%d year' : '%d years', $years),
        };

        return $ahead ? 'in ' . $span : $span . ' ago';
    }

    private function daysSince(DateTimeInterface $value, DateTimeImmutable $now): int
    {
        $utc = new DateTimeZone('UTC');
        $then = DateTimeImmutable::createFromInterface($value)->setTimezone($utc);
        $now = $now->setTimezone($utc);

        return (int) $then->setTime(0, 0)->diff($now->setTime(0, 0))->days;
    }

    /** Machine-readable UTC instant for the datetime attribute, e.g. "2026-09-26T19:30:00+00:00". */
    public function isoUtc(DateTimeInterface $value): string
    {
        return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('c');
    }

    private function zone(?string $timezone): DateTimeZone
    {
        if ($timezone === null || $timezone === '') {
            return new DateTimeZone('UTC');
        }

        try {
            return new DateTimeZone($timezone);
        } catch (Exception) {
            // A stale or mistyped profile value must not break a page or an email.
            return new DateTimeZone('UTC');
        }
    }

    private function zoneLabel(DateTimeImmutable $local): string
    {
        $offset = $local->getOffset();
        if ($offset === 0) {
            return 'UTC';
        }

        $minutes = intdiv(abs($offset), 60);
        $label = sprintf('UTC%s%d', $offset < 0 ? "\u{2212}" : '+', intdiv($minutes, 60));

        return $minutes % 60 === 0 ? $label : sprintf('%s:%02d', $label, $minutes % 60);
    }
}
