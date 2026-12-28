<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Enum\DatePartEnum;
use App\Enum\DateStyleEnum;
use App\Service\DateTimeFormatter;
use DateTimeInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * {{ time_tag(match.timestamp, 'datetime') }} – the one way templates show a date.
 *
 * It writes a <time> element in UTC. The "when" Stimulus controller then shows the
 * viewer's local time and keeps the UTC time in a tooltip. Without JavaScript the
 * UTC text stays, and it says "UTC", so it is never misread as local time.
 * A date with a clock is written as two parts (DatePartEnum).
 */
final class DateTimeExtension extends AbstractExtension
{
    public function __construct(
        private readonly DateTimeFormatter $formatter,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('zone_name', [$this, 'zoneName']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('time_tag', [$this, 'timeTag'], ['is_safe' => ['html']]),
        ];
    }

    /**
     * @param string $style a DateStyleEnum value: full, datetime, short, month, day, ago, or age
     */
    public function timeTag(DateTimeInterface $value, string $style = 'full'): string
    {
        $dateStyle = DateStyleEnum::from($style);

        return sprintf(
            '<time class="when" datetime="%s" data-controller="when" data-when-style-value="%s">%s</time>',
            $this->escape($this->formatter->isoUtc($value)),
            $this->escape($dateStyle->value),
            $this->written($this->formatter->parts($value, $dateStyle)),
        );
    }

    /**
     * A date of one part is plain text. Two parts are marked, in the order
     * given, with one space between: neither breaks inside, and a narrow list
     * breaks the line between them. assets/controllers/when_controller.js
     * writes the same.
     *
     * @param list<array{kind: DatePartEnum, text: string}> $parts
     */
    private function written(array $parts): string
    {
        if (count($parts) === 1) {
            return $this->escape($parts[0]['text']);
        }

        return implode(' ', array_map(
            fn (array $part): string => sprintf(
                '<span class="when__part when__part--%s">%s</span>',
                $part['kind']->value,
                $this->escape($part['text']),
            ),
            $parts,
        ));
    }

    /**
     * A zone as the time zone field lists it (Symfony's TimezoneType):
     * "America/New_York" is "America / New York". The browser side has the
     * same in assets/lib/local_time.js (zoneName).
     */
    public function zoneName(string $zone): string
    {
        return str_replace(['/', '_'], [' / ', ' '], $zone);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
