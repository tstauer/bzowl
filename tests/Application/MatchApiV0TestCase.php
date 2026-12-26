<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchReportEntity;
use App\Entity\ServerEntity;
use App\Service\MatchApiV0Settings;

/**
 * Requests the way the game server plugin from before the match API sends them:
 * a form, and the token as the password in the address of the website.
 */
abstract class MatchApiV0TestCase extends MatchApiTestCase
{
    protected const string PATH = '/api/v0/matches';

    protected ServerEntity $server;
    protected string $token;
    /** To be changed before the first request. */
    protected bool $enabled = true;
    private bool $isSet = false;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->server, $this->token] = $this->persistServerWithToken();
    }

    /**
     * @param list<string>          $red    BZIDs
     * @param list<string>          $green  BZIDs
     * @param array<string, string> $change fields that differ from an ordinary official match
     *
     * @return array<string, string>
     */
    protected function matchForm(array $red, array $green, array $change = []): array
    {
        return array_merge([
            'query' => 'reportMatch',
            'apiVersion' => '1',
            'matchType' => 'official',
            'teamOneColor' => 'Red',
            'teamTwoColor' => 'Green',
            'teamOneWins' => '3',
            'teamTwoWins' => '1',
            'duration' => '30',
            'matchTime' => '2026-09-01 19:59:00',
            'server' => $this->server->host . ':' . $this->server->port,
            'port' => (string) $this->server->port,
            'replayFile' => '20260901-1959-offi.rec',
            'teamOnePlayers' => implode(',', $red),
            'teamTwoPlayers' => implode(',', $green),
            'teamOneIPs' => implode(',', array_fill(0, count($red), '198.51.100.7')),
            'teamTwoIPs' => implode(',', array_fill(0, count($green), '198.51.100.8')),
        ], $change);
    }

    /**
     * @param array<string, string> $fields
     */
    protected function postForm(array $fields, ?string $token, string $path = self::PATH): void
    {
        $server = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode('any-name:' . $token);
        }

        if (!$this->isSet) {
            static::getContainer()->set(MatchApiV0Settings::class, new MatchApiV0Settings($this->enabled, self::PATH));
            $this->isSet = true;
        }
        $this->client->request('POST', $path, $fields, server: $server);
    }

    /**
     * What the players read in the chat: the game shows every line to everyone.
     */
    protected function chat(): string
    {
        $response = $this->client->getResponse();
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));

        return (string) $response->getContent();
    }

    /**
     * @return list<MatchReportEntity>
     */
    protected function receipts(): array
    {
        return $this->entityManager->getRepository(MatchReportEntity::class)->findBy(['server' => $this->server]);
    }

    /**
     * @return list<string> two BZIDs nobody else has
     */
    protected function twoBzids(): array
    {
        return [$this->uniqueBzid(), $this->uniqueBzid()];
    }
}
