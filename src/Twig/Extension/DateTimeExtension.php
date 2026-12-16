<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Enum\DateStyleEnum;
use App\Service\DateTimeFormatter;
use DateTimeInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * {{ time_tag(match.timestamp, 'datetime') }} – the one way templates show a date.
 *
 * It writes a <time> element in UTC. The "when" Stimulus controller then shows the
 * viewer's local time and keeps the UTC time in a tooltip. Without JavaScript the
 * UTC text stays, and it says "UTC", so it is never misread as local time.
 */
final class DateTimeExtension extends AbstractExtension
{
    public function __construct(
        private readonly DateTimeFormatter $formatter,
    ) {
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
            $this->escape($this->formatter->format($value, $dateStyle)),
        );
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
