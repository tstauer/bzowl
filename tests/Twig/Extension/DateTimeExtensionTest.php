<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Service\DateTimeFormatter;
use App\Tests\Repository\DefaultTimezoneTrait;
use App\Twig\Extension\DateTimeExtension;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use ValueError;

/**
 * time_tag() writes the <time> element the "when" Stimulus controller converts.
 * Its output must be the same for every visitor (it will be cached), so it never
 * depends on a time zone: not the server's, not the viewer's.
 */
final class DateTimeExtensionTest extends TestCase
{
    use DefaultTimezoneTrait;

    public function testWritesUtcTextWithTheInstantAndTheStyleForTheController(): void
    {
        $html = $this->extension()->timeTag(new DateTimeImmutable('2026-09-26T23:30:00Z'), 'datetime');

        self::assertSame(
            '<time class="when" datetime="2026-09-26T23:30:00+00:00" data-controller="when" data-when-style-value="datetime">Sat 26 Sep 2026, 23:30 UTC</time>',
            $html,
        );
    }

    public function testDefaultsToTheFullStyle(): void
    {
        $time = (new Crawler($this->extension()->timeTag(new DateTimeImmutable('2026-09-26T23:30:00Z'))))->filter('time');

        self::assertSame('full', $time->attr('data-when-style-value'));
        self::assertSame('Sat, 26 Sep 2026, 23:30 UTC', $time->text());
    }

    public function testOutputIsTheSameWhateverTheServerOrInputZone(): void
    {
        $utc = $this->extension()->timeTag(new DateTimeImmutable('2026-09-26T23:30:00Z'));

        $this->useDefaultTimezone(self::FAR_FROM_UTC);
        $berlinInput = new DateTimeImmutable('2026-09-27 01:30:00', new DateTimeZone('Europe/Berlin'));

        self::assertSame($utc, $this->extension()->timeTag($berlinInput));
    }

    public function testUnknownStylesFailLoudly(): void
    {
        $this->expectException(ValueError::class);

        $this->extension()->timeTag(new DateTimeImmutable(), 'long');
    }

    private function extension(): DateTimeExtension
    {
        return new DateTimeExtension(new DateTimeFormatter());
    }
}
