<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The policy a visitor gets on a live site. The development setup adds to it,
 * so a script that a live site blocks can still run there and in the browser tests.
 */
final class ContentSecurityPolicyTest extends WebTestCase
{
    private Crawler $page;

    /** @var list<string> */
    private array $scriptSources;

    protected function setUp(): void
    {
        $client = static::createClient();
        $this->page = $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $policy = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        self::assertSame(1, preg_match('/(?:^|;)\s*script-src ([^;]+)/', $policy, $match), $policy);
        $this->scriptSources = explode(' ', trim($match[1]));
    }

    /**
     * The import map replaces a stylesheet that a script imports with an empty
     * "data:" script. One blocked import stops every script of the page.
     */
    public function testTheScriptsOfAPageMayLoadWhatTheImportMapNames(): void
    {
        $importMap = json_decode($this->page->filter('script[type="importmap"]')->text(), true, flags: JSON_THROW_ON_ERROR);
        $dataScripts = array_filter($importMap['imports'], static fn (string $address): bool => str_starts_with($address, 'data:'));

        self::assertNotEmpty($dataScripts, 'Without such an entry the policy no longer needs strict-dynamic.');
        self::assertContains("'strict-dynamic'", $this->scriptSources);
    }

    /** With 'strict-dynamic' only the nonce lets a script tag run. */
    public function testEveryScriptTagCarriesTheNonceOfThePolicy(): void
    {
        $scripts = $this->page->filter('script');
        self::assertGreaterThan(0, $scripts->count());

        foreach ($scripts->extract(['nonce']) as $nonce) {
            self::assertContains(sprintf("'nonce-%s'", $nonce), $this->scriptSources);
        }
    }

    public function testThePolicyAllowsNoInlineAndNoDataScripts(): void
    {
        self::assertNotContains("'unsafe-inline'", $this->scriptSources);
        self::assertNotContains('data:', $this->scriptSources);
    }
}
