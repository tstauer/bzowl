<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** A screen reader says "navigation" itself: "Main navigation" would be read as "Main navigation, navigation". */
final class LayoutNavigationTest extends WebTestCase
{
    public function testNoNavigationSaysItsRoleTwice(): void
    {
        $names = static::createClient()->request('GET', '/teams')
            ->filter('nav')->each(static fn(Crawler $nav): string => (string) $nav->attr('aria-label'));

        self::assertContains('Main', $names);
        self::assertSame([], array_filter($names, static fn(string $name): bool => $name === '' || stripos($name, 'navigation') !== false));
    }
}
