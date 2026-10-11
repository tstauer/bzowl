<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ServerEntity;
use App\Repository\ServerRepository;
use App\Service\ServerApiTokenService;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Gives a game server the token it needs to report matches, or takes it away.
 *
 * A stopgap: league admins are going to do this on the website, so that no
 * operator of the web server has to be asked. The token is shown once; the
 * website keeps only a hash of it.
 */
#[AsCommand(name: 'app:server:token', description: 'Issue or revoke the match API token of a game server.')]
final readonly class ServerTokenCommand
{
    public function __construct(
        private ServerRepository $serverRepository,
        private ServerApiTokenService $tokenService,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The id or the name of the server, as on the server list')]
        string $server,
        #[Option(description: 'Take the token away instead of issuing a new one')]
        bool $revoke = false,
    ): int {
        $entity = $this->findServer($server);
        if ($entity === null) {
            $io->error(sprintf('There is no server with the id or name "%s".', $server));

            return Command::FAILURE;
        }

        if ($revoke) {
            if ($this->tokenService->revoke($entity)) {
                $io->success(sprintf('"%s" can no longer report matches.', $entity->name));
            } else {
                $io->info(sprintf('"%s" has no token.', $entity->name));
            }

            return Command::SUCCESS;
        }

        if ($this->tokenService->hasToken($entity)) {
            $io->warning(sprintf('"%s" had a token. It stops working now.', $entity->name));
        }

        $token = $this->tokenService->issue($entity);

        $io->writeln(sprintf('Token for "%s" (%s:%d):', $entity->name, $entity->host, $entity->port));
        $io->newLine();
        $io->writeln($token);
        $io->newLine();
        $io->note('Copy it now: it is not stored and cannot be shown again.');

        return Command::SUCCESS;
    }

    private function findServer(string $idOrName): ?ServerEntity
    {
        if (ctype_digit($idOrName)) {
            $server = $this->serverRepository->find((int) $idOrName);
            if ($server !== null) {
                return $server;
            }
        }

        // Not an id after all: a server can be called "42".
        return $this->serverRepository->findOneBy(['name' => $idOrName]);
    }
}
