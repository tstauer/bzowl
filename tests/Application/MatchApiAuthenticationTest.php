<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Service\ServerApiTokenService;

/**
 * Only a game server with a valid token may call the match API. Every refusal
 * is a JSON answer, never the login redirect of the website.
 */
final class MatchApiAuthenticationTest extends MatchApiTestCase
{
    private const string PATH = '/api/v1/matches/lineup';

    public function testRequestWithoutTokenIsRefused(): void
    {
        $this->postJson(self::PATH, '{}', null);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('Bearer', $this->client->getResponse()->headers->get('WWW-Authenticate'));
        $data = $this->json();
        self::assertSame('error', $data['status']);
        self::assertSame('unauthorized', $data['code']);
    }

    public function testUnknownTokenIsRefused(): void
    {
        $this->persistServerWithToken();

        $this->postJson(self::PATH, '{}', str_repeat('0', 64));

        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->json()['code']);
    }

    public function testOtherAuthorizationSchemesAreRefused(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->client->request('POST', self::PATH, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Basic ' . $token,
        ], content: '{}');

        self::assertResponseStatusCodeSame(401);
    }

    public function testValidTokenReachesTheEndpoint(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson(self::PATH, '{}', $token);

        // The empty request is not a lineup, but it got past the door.
        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->json()['code']);
    }

    public function testRevokedTokenIsRefused(): void
    {
        [$server, $token] = $this->persistServerWithToken();
        static::getContainer()->get(ServerApiTokenService::class)->revoke($server);

        $this->postJson(self::PATH, '{}', $token);

        self::assertResponseStatusCodeSame(401);
    }

    public function testReplacedTokenIsRefused(): void
    {
        [$server, $oldToken] = $this->persistServerWithToken();
        $newToken = static::getContainer()->get(ServerApiTokenService::class)->issue($server);

        $this->postJson(self::PATH, '{}', $oldToken);
        self::assertResponseStatusCodeSame(401);

        $this->postJson(self::PATH, '{}', $newToken);
        self::assertResponseStatusCodeSame(422);
    }

    public function testLoggedInPlayerWithoutTokenIsRefused(): void
    {
        // The API knows game servers only: a browser session is not a way in.
        $this->client->request('GET', '/login/test/admin1');
        self::assertResponseRedirects('/');

        $this->postJson(self::PATH, '{}', null);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnswersAreNeverCachedAndStartNoSession(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson(self::PATH, '{}', $token);

        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
        self::assertFalse($headers->has('Set-Cookie'));
    }

    public function testUnknownApiPathAnswersWithJson(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson('/api/v1/no-such-endpoint', [], $token);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->json()['code']);
    }

    public function testWrongMethodAnswersWithJson(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->client->request('GET', self::PATH, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->json()['code']);
    }

    public function testPercentEncodedPathIsStillTheApi(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson('/%61pi/v1/matches/lineup', '{}', $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('validation_failed', $this->json()['code']);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }
}
