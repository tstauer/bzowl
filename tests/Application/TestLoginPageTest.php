<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Test-only login path for E2E tests (route: /login/test/{username}).
 *
 * These tests pin the security fence from both sides: the login must work in
 * the environments the E2E stack runs in, and production must not even know
 * the route (router 404) so no controller or authenticator code can run there.
 */
final class TestLoginPageTest extends WebTestCase
{
    public function testLoginEstablishesAnAuthenticatedSession(): void
    {
        $client = static::createClient();

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
        self::assertNotNull($user, 'The test database must contain the fixture user "admin1" (DefaultUsersStory).');

        $client->request('GET', '/login/test/admin1');

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        // The base layout greets authenticated users and offers logout, while
        // anonymous visitors see the BZBB login link instead.
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Hello admin1!', $content);
        self::assertStringContainsString('logout', $content);
    }

    public function testLoginFailsVisiblyForUnknownFixtureUsers(): void
    {
        $client = static::createClient();

        $client->request('GET', '/login/test/no-such-persona');

        // Unknown users must fail authentication, never be created implicitly —
        // personas are pinned to the fixture stories on purpose.
        self::assertResponseStatusCodeSame(403);
    }

    public function testRouteIsAbsentInProduction(): void
    {
        // The outer fence layer: the route is only imported in dev/test
        // (config/routes/test_login.yaml), so production 404s from the router
        // before any application code gets a chance to run.
        $kernel = static::createKernel(['environment' => 'prod', 'debug' => false]);
        $kernel->boot();

        $router = $kernel->getContainer()->get('router');

        self::assertNull($router->getRouteCollection()->get('app_login_test'));
    }
}
