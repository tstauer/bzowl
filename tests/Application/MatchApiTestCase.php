<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Service\ServerApiTokenService;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Shared setup for the match API tests: a game server with a token, teams with
 * players that have a BZID, and JSON requests the way a game server sends them.
 */
abstract class MatchApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    // The website judges a report by its age. With today's date, the tests
    // would start to fail a week after they were written.
    protected const string NOW = '2026-09-01 20:00:00 UTC';

    protected KernelBrowser $client;
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        static::mockTime(static::NOW);
        $this->client = static::createClient();
        // One kernel across requests, so the rolled-back transaction below
        // keeps this data away from the fixture data other tests read.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // The test database is SQLite, which only enforces foreign keys when asked,
        // and only outside a transaction. The API relies on one of them: a receipt
        // loses its match when the match is deleted (ON DELETE SET NULL). The league
        // runs on MySQL, where foreign keys are always enforced.
        $connection = $this->entityManager->getConnection();
        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $connection->executeStatement('PRAGMA foreign_keys = ON');
        }
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    /**
     * What the match API writes into its log from now on.
     */
    protected function recordLog(): TestHandler
    {
        $log = new TestHandler();
        static::getContainer()->get('monolog.logger.match_api')->pushHandler($log);

        return $log;
    }

    protected function persistServer(): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'api-test-' . bin2hex(random_bytes(6));
        $server->owner = 'api-test';
        $server->host = bin2hex(random_bytes(6)) . '.example.org';
        $this->entityManager->persist($server);
        $this->entityManager->flush();

        return $server;
    }

    /**
     * A server that may call the API, and the token it sends.
     *
     * @return array{ServerEntity, string}
     */
    protected function persistServerWithToken(): array
    {
        $server = $this->persistServer();
        $token = static::getContainer()->get(ServerApiTokenService::class)->issue($server);

        return [$server, $token];
    }

    /**
     * A team whose members have the given BZIDs. The first one is the captain.
     *
     * @param list<string> $bzids
     */
    protected function persistTeam(array $bzids): TeamEntity
    {
        $members = array_map($this->persistPlayer(...), $bzids);

        $team = new TeamEntity($members[0] ?? null);
        $team->name = 'api-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        foreach ($members as $member) {
            $member->team = $team;
            $team->members->add($member);
        }
        $this->entityManager->flush();

        return $team;
    }

    protected function persistPlayer(string $bzid): UserEntity
    {
        $player = new UserEntity();
        $player->username = 'api-test-' . $bzid . '-' . bin2hex(random_bytes(4));
        $player->bzbbId = $bzid;
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        return $player;
    }

    /**
     * A BZID no fixture user has, so tests can never pick up each other's players.
     */
    protected function uniqueBzid(): string
    {
        return (string) random_int(900_000_000, 999_999_999);
    }

    /**
     * @param array<string, mixed>|string $payload an array is sent as JSON, a string as it is
     */
    protected function postJson(string $path, array|string $payload, ?string $token): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }

        $this->client->request(
            'POST',
            $path,
            server: $server,
            content: is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * The response body. Every answer of the API is a JSON object with a
     * "status", because the game server cannot read the HTTP status code.
     *
     * @return array<string, mixed>
     */
    protected function json(): array
    {
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        $data = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertArrayHasKey('status', $data);

        return $data;
    }
}
