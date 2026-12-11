<?php

declare(strict_types=1);

namespace App\Service;

use App\Integration\BZFlag\Bzfutils;
use App\Entity\ServerEntity;
use App\Repository\ServerRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ServerListService
{
    private DateInterval $threshold;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private ServerRepository $serverRepository,
        private Bzfutils $bzfutils,
        private CacheItemPoolInterface $cache,
    ) {
        // 5 minutes
        $this->threshold = new DateInterval('PT5M');
    }

    public function getStats(): array
    {
        return array_map(static fn (ServerEntity $server): array => $server->toArray(), $this->getServers());
    }

    /**
     * Every tracked server, each asked again when its last answer is older
     * than the check interval. One that gave no answer waits for the interval
     * too: while it is down, each question holds the request until the
     * connection times out.
     *
     * @return list<ServerEntity>
     */
    public function getServers(): array
    {
        $outdatedAfter = new DateTimeImmutable()->sub($this->threshold);

        $servers = $this->serverRepository->findAll();
        foreach ($servers as $server) {
            if (!$server->lastPlayerUpdate || $server->lastPlayerUpdate < $outdatedAfter) {
                $unanswered = $this->cache->getItem('server.unanswered.' . hash('xxh128', $server->host . ':' . $server->port));
                if (!$unanswered->isHit() && !$this->updatePlayers($server)) {
                    $this->cache->save($unanswered->set(true)->expiresAfter($this->threshold));
                }
            }
        }
        $this->entityManager->flush();

        return array_values($servers);
    }

    /** @return bool whether the server answered */
    private function updatePlayers(ServerEntity $server): bool
    {
        $now = new DateTimeImmutable();
        try {

            $data = $this->bzfutils->query($server->host, $server->port);
            $numPlayers = $data['numPlayers'] ?? null;

            // the server is not responding correctly
            if (is_null($numPlayers)) {
                return false;
            }

            // The callsign field has a fixed size; unpack keeps its padding.
            $callsigns = array_values(array_map(
                static fn (array $player): string => rtrim((string) $player['sign'], "\0"),
                $data['player'] ?? [],
            ));
            $server->currentPlayers = $numPlayers;
            $server->currentCallsigns = $callsigns;
            // The time of the last answer: "Online now" tells a silent server by its age.
            $server->lastPlayerUpdate = $now;
        } catch (Throwable $e) {
            $this->logger->error('Failed to update players for server', [
                'server' => $server->name,
                'exception' => $e,
            ]);

            return false;
        }

        $this->entityManager->persist($server);

        return true;
    }
}
