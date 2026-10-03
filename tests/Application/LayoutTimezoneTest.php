<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The layout tells the browser which zone to show times in. A logged-in player's
 * profile zone wins over the browser's (<html data-user-timezone>); anonymous pages
 * carry nothing per-visitor, so they stay the same for everyone.
 */
final class LayoutTimezoneTest extends WebTestCase
{
    private KernelBrowser $client;
    private ?string $originalTimezone = null;
    private ?UserEntity $changedUser = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        // The test database is shared: put the persona's zone back.
        if ($this->changedUser !== null) {
            $this->setProfileTimezone('referee1', $this->originalTimezone);
        }
        parent::tearDown();
    }

    public function testAnonymousPagesCarryNoViewerZoneAndSayUtc(): void
    {
        $crawler = $this->client->request('GET', '/news');

        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('html')->attr('data-user-timezone'));
        $footer = $crawler->filter('.site-footer__timezone');
        self::assertSame('Times in UTC', preg_replace('/\s+/', ' ', trim($footer->text())));
        self::assertSame('timezone', $footer->filter('span')->attr('data-controller'));
        self::assertCount(0, $footer->filter('a'), 'anonymous visitors have no profile to change');
    }

    public function testTheProfileZoneIsHandedToTheBrowser(): void
    {
        $this->setProfileTimezone('referee1', 'Asia/Tokyo');
        $this->logIn('referee1');

        $crawler = $this->client->request('GET', '/news');

        self::assertSame('Asia/Tokyo', $crawler->filter('html')->attr('data-user-timezone'));
        $change = $crawler->filter('.site-footer__timezone a');
        self::assertSame(sprintf('/users/%d/edit', $this->changedUser?->id), $change->attr('href'));
    }

    public function testWithoutAProfileZoneTheBrowserDecides(): void
    {
        $this->setProfileTimezone('referee1', null);
        $this->logIn('referee1');

        $crawler = $this->client->request('GET', '/news');

        self::assertNull($crawler->filter('html')->attr('data-user-timezone'));
    }

    private function setProfileTimezone(string $username, ?string $timezone): void
    {
        $container = static::getContainer();
        $user = $container->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s".', $username));

        if ($this->changedUser === null) {
            $this->originalTimezone = $user->timezone;
            $this->changedUser = $user;
        }
        $user->timezone = $timezone;
        $container->get('doctrine')->getManager()->flush();
    }

    private function logIn(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
