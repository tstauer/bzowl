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
        $local = DateTimeImmutable::createFromInterface($value)->setTimezone($this->zone($timezone));
        $text = $local->format($style->pattern());

        return $style->hasTime() ? $text . ' ' . $this->zoneLabel($local) : $text;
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
