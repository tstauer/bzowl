<?php

declare(strict_types=1);

namespace App\Tests\Application;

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
}
