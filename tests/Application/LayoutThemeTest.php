<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Enum\ThemeEnum;
use App\Subscriber\ThemeSubscriber;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A visitor who has not chosen a theme sees Daylight, the adopted design
 * (docs/design/daylight.md). Which theme a new visitor meets is a product
 * decision, so this test names it and changes together with
 * ThemeEnum::getDefault().
 */
final class LayoutThemeTest extends WebTestCase
{
    public function testAFirstTimeVisitorGetsDaylight(): void
    {
        $crawler = static::createClient()->request('GET', '/news');

        self::assertResponseIsSuccessful();
        self::assertSame('daylight', $crawler->filter('html')->attr('data-theme'));
        self::assertSame('daylight', $crawler->filter('#theme-switcher option[selected]')->attr('value'));
    }

    /** The browser would find the font only in the stylesheet, and text would move when it arrives. */
    public function testDaylightLoadsItsFontBeforeTheStylesheetNamesIt(): void
    {
        $crawler = static::createClient()->request('GET', '/news');

        $fonts = $crawler->filter('link[rel="preload"][as="font"]');
        self::assertCount(1, $fonts);
        self::assertMatchesRegularExpression('#^/assets/fonts/atkinson-hyperlegible-next-latin-wght-normal-[\w-]+\.woff2$#', (string) $fonts->attr('href'));
        self::assertSame('font/woff2', $fonts->attr('type'));
        // Without it, the browser loads the font a second time.
        self::assertNotNull($fonts->attr('crossorigin'));
    }

    public function testAThemeWithoutAWebFontLoadsNone(): void
    {
        $client = static::createClient();
        foreach (ThemeEnum::cases() as $theme) {
            if ($theme === ThemeEnum::DAYLIGHT) {
                continue;
            }
            $crawler = $client->request('GET', '/news', server: ['HTTP_' . str_replace('-', '_', strtoupper(ThemeSubscriber::THEME_HEADER_NAME)) => $theme->value]);

            self::assertSame($theme->value, $crawler->filter('html')->attr('data-theme'));
            self::assertCount(0, $crawler->filter('link[rel="preload"][as="font"]'), $theme->value);
        }
    }
}
