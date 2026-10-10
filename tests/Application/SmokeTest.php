<?php

declare(strict_types=1);

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SmokeTest extends WebTestCase
{
    #[DataProvider('providePublicUrls')]
    public function testPageDoesNotThrowError(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertLessThan(
            500,
            $client->getResponse()->getStatusCode(),
            sprintf("The %s URL returned a 500 error. Response:\n%s", $url, substr((string) $client->getResponse()->getContent(), 0, 1000))
        );
    }

    public function testHomepageNavContainsNewsLink(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $link = $crawler->filter('nav.nav a[href="/news"]');
        $this->assertCount(1, $link, 'The main navigation should contain a link to /news.');
        $this->assertSame('News', trim($link->text()));
    }

    public static function providePublicUrls(): \Generator
    {
        yield 'Home page' => ['/'];
        yield 'Login page' => ['/login/bzbb'];
        yield 'Messages list' => ['/messages'];
        yield 'Servers list' => ['/servers'];
        yield 'Teams list' => ['/teams'];
        yield 'Users list' => ['/users'];
        yield 'Matches list' => ['/matches'];
        yield 'Seasons' => ['/seasons'];
        yield 'News list' => ['/news'];
        // Existing entry renders (200), missing id answers 404 — both are fine here,
        // this test only guards against server errors.
        yield 'News show' => ['/news/1'];
    }
}
