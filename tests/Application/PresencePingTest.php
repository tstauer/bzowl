<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The presence heartbeat endpoint behind "Online now": logged-in players only,
 * POST only, and only from our own pages (Fetch Metadata / Origin).
 */
final class PresencePingTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLoggedInPlayerHeartbeatIsRecorded(): void
    {
        $this->logInAsFixturePersona('player');
        // Another test may have pinged moments ago; within the write throttle
        // the stored heartbeat stays, so "recent" is all we can assert.
        $recent = new \DateTimeImmutable(sprintf('-%d seconds', UserPresenceRepository::WRITE_THROTTLE_SECONDS + 5));

        $this->client->request('POST', '/presence', server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(204);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player']);
        $presence = static::getContainer()->get(UserPresenceRepository::class)->findOneBy(['user' => $player->id]);
        self::assertNotNull($presence);
        self::assertGreaterThanOrEqual($recent, $presence->lastSeenAt);
    }

    public function testAnonymousHeartbeatIsNotAccepted(): void
    {
        $this->client->request('POST', '/presence', server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertNotSame(204, $this->client->getResponse()->getStatusCode());
    }

    public function testCrossSiteHeartbeatIsForbidden(): void
    {
        $this->logInAsFixturePersona('player');

        $this->client->request('POST', '/presence', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testForeignOriginIsForbiddenWithoutFetchMetadata(): void
    {
        $this->logInAsFixturePersona('player');

        $this->client->request('POST', '/presence', server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testGetIsNotAHeartbeat(): void
    {
        $this->logInAsFixturePersona('player');

        $this->client->request('GET', '/presence');

        // The route is POST-only; GET falls through to the CMS catch-all
        // (DynamicPageController, priority -1), which knows no such page.
        self::assertResponseStatusCodeSame(404);
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
