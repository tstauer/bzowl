<?php

declare(strict_types=1);

namespace App\Service;

use App\Integration\BZFlag\Bzfutils;
use App\Entity\ServerEntity;
use App\Repository\ServerRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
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
     * than the check interval.
     *
     * @return list<ServerEntity>
     */
    public function getServers(): array
    {
        $outdatedAfter = new DateTimeImmutable()->sub($this->threshold);

        $servers = $this->serverRepository->findAll();
        foreach ($servers as $server) {
            if (!$server->lastPlayerUpdate || $server->lastPlayerUpdate < $outdatedAfter) {
                $this->updatePlayers($server);
            }
        }
        $this->entityManager->flush();

        return array_values($servers);
    }

    private function updatePlayers(ServerEntity $server): void
    {
        $now = new DateTimeImmutable();
        try {

            $data = $this->bzfutils->query($server->host, $server->port);
            $numPlayers = $data['numPlayers'] ?? null;

            // the server is not responding correctly
            if (is_null($numPlayers)) {
                return;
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
        }

        $this->entityManager->persist($server);
    }
}
