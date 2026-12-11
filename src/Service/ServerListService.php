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
        $now = new DateTimeImmutable();
        $outdatedAfter = $now->sub($this->threshold);
        $stats = [];

        $servers = $this->serverRepository->findAll();
        foreach ($servers as $server) {
            if (!$server->lastPlayerUpdate || $server->lastPlayerUpdate < $outdatedAfter) {
                $this->updatePlayers($server);
            }
            $stats[] = $server->toArray();
        }
        $this->entityManager->flush();

        return $stats;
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

            $server->currentPlayers = $numPlayers;
            // The callsign field has a fixed size; unpack keeps its padding.
            $server->currentCallsigns = array_values(array_map(
                static fn (array $player): string => rtrim((string) $player['sign'], "\0"),
                $data['player'] ?? [],
            ));
        } catch (Throwable $e) {
            $this->logger->error('Failed to update players for server', [
                'server' => $server->name,
                'exception' => $e,
            ]);
        }

        $server->lastPlayerUpdate = $now;

        $this->entityManager->persist($server);
    }
}
