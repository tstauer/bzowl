<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\ServerEntity;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ServerImport
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param iterable<OldServer> $servers
     *
     * @return int how many
     */
    public function import(iterable $servers, ImportReport $report): int
    {
        $seen = [];
        $taken = 0;
        foreach ($servers as $old) {
            // Both are unique here.
            $name = 'name ' . UniqueNames::key($old->name);
            $address = 'address ' . strtolower($old->host) . ':' . $old->port;
            if (isset($seen[$name]) || isset($seen[$address])) {
                $report->note('Servers with the name or the address of another one, left out', $old->name);
                continue;
            }
            $seen[$name] = $seen[$address] = true;

            $server = new ServerEntity();
            $server->name = $old->name;
            $server->host = $old->host;
            $server->port = $old->port;
            $server->owner = $old->owner;
            // Not asked yet.
            $server->lastPlayerUpdate = null;
            $this->entityManager->persist($server);
            ++$taken;
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $taken;
    }
}
