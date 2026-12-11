<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ServerEntity;
use App\Integration\BZFlag\Bzfutils;
use App\Repository\ServerRepository;
use App\Service\ServerListService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The server tracker keeps who plays on each league server, by callsign, for
 * "Online now" (design/daylight README "Players: 'Online now', each player
 * once"; the tracker watches league servers only, the user 2026-12-11).
 */
final class ServerListServiceTest extends TestCase
{
    public function testAnAnswerKeepsTheCountAndEveryCallsign(): void
    {
        $server = $this->server();
        $this->service($server, [
            'numPlayers' => 2,
            // unpack('a32sign') keeps the padding of the fixed-size field.
            'player' => [
                3 => ['id' => 3, 'sign' => "Alice\0\0\0\0", 'team' => 1],
                7 => ['id' => 7, 'sign' => "Zoë_K\0\0", 'team' => 2],
            ],
        ])->getStats();

        self::assertSame(2, $server->currentPlayers);
        self::assertSame(['Alice', 'Zoë_K'], $server->currentCallsigns);
        self::assertNotNull($server->lastPlayerUpdate);
    }

    public function testAnEmptyServerKeepsNoCallsigns(): void
    {
        $server = $this->server();
        $server->currentCallsigns = ['Gone'];

        $this->service($server, ['numPlayers' => 0])->getStats();

        self::assertSame(0, $server->currentPlayers);
        self::assertSame([], $server->currentCallsigns);
    }

    public function testAServerThatGivesNoAnswerKeepsWhatItHad(): void
    {
        $server = $this->server();
        $server->currentPlayers = 1;
        $server->currentCallsigns = ['Alice'];

        $this->service($server, ['error' => 'no answer'])->getStats();

        self::assertSame(['Alice'], $server->currentCallsigns);
    }

    public function testAQueryThatFailsLeavesTheLastAnswerAsItWas(): void
    {
        $server = $this->server();
        $lastAnswer = $server->lastPlayerUpdate;
        $repository = $this->createStub(ServerRepository::class);
        $repository->method('findAll')->willReturn([$server]);
        $bzfutils = $this->createStub(Bzfutils::class);
        $bzfutils->method('query')->willThrowException(new \RuntimeException('broken packet'));

        new ServerListService($this->createStub(EntityManagerInterface::class), new NullLogger(), $repository, $bzfutils)->getServers();

        // "Online now" tells a silent server by the age of its last answer.
        self::assertSame($lastAnswer, $server->lastPlayerUpdate);
    }

    private function server(): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'Owl CTF';
        $server->host = 'league.bzflag.example';
        $server->lastPlayerUpdate = new DateTimeImmutable('-1 hour');

        return $server;
    }

    /** @param array<string, mixed> $answer what Bzfutils::query() gives */
    private function service(ServerEntity $server, array $answer): ServerListService
    {
        $repository = $this->createStub(ServerRepository::class);
        $repository->method('findAll')->willReturn([$server]);
        $bzfutils = $this->createStub(Bzfutils::class);
        $bzfutils->method('query')->willReturn($answer);

        return new ServerListService($this->createStub(EntityManagerInterface::class), new NullLogger(), $repository, $bzfutils);
    }
}
