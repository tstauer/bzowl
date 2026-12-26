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
 *
 * A league that moves here hands out its tokens before the move, when this
 * website knows no servers yet: --prepare makes a token and its hash, and
 * --hash enters the hash after the import. The list of hashes is no secret.
 */
#[AsCommand(name: 'app:server:token', description: 'Issue or revoke the match API token of a game server.')]
final readonly class ServerTokenCommand
{
    // A token looks like its hash. Without a mark, one could be entered for the other.
    private const string HASH_PREFIX = 'sha256:';

    public function __construct(
        private ServerRepository $serverRepository,
        private ServerApiTokenService $tokenService,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The id or the name of the server, as on the server list')]
        ?string $server = null,
        #[Option(description: 'Take the token away instead of issuing a new one')]
        bool $revoke = false,
        #[Option(description: 'Make a token and its hash for a server that is not on the list yet; nothing is stored')]
        bool $prepare = false,
        #[Option(description: 'Give the server the token this hash was made from, see --prepare')]
        ?string $hash = null,
    ): int {
        if ($prepare) {
            return $this->prepare($io);
        }

        if ($server === null) {
            $io->error('Name the server by its id or its name. Only --prepare works without one.');

            return Command::FAILURE;
        }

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

        if ($hash !== null) {
            if (preg_match('/^' . self::HASH_PREFIX . '([0-9a-f]{64})\z/i', trim($hash), $matches) !== 1) {
                $io->error(sprintf('A hash starts with "%s", as --prepare shows it. Without it, this may be the token itself.', self::HASH_PREFIX));

                return Command::FAILURE;
            }

            $hash = strtolower($matches[1]);
            $owner = $this->tokenService->findServerByHash($hash);
            if ($owner === $entity) {
                $io->success(sprintf('"%s" has this token already.', $entity->name));

                return Command::SUCCESS;
            }
            if ($owner !== null) {
                $io->error(sprintf('This is the token of "%s". Every server needs its own.', $owner->name));

                return Command::FAILURE;
            }
        }

        if ($this->tokenService->hasToken($entity)) {
            $io->warning(sprintf('"%s" had a token. It stops working now.', $entity->name));
        }

        if ($hash !== null) {
            $this->tokenService->accept($entity, $hash);
            $io->success(sprintf('"%s" can report matches with its token.', $entity->name));

            return Command::SUCCESS;
        }

        $token = $this->tokenService->issue($entity);

        $io->writeln(sprintf('Token for "%s" (%s:%d):', $entity->name, $entity->host, $entity->port));
        $io->newLine();
        $io->writeln($token);
        $io->newLine();
        $io->note('Copy it now: it is not stored and cannot be shown again.');

        return Command::SUCCESS;
    }

    private function prepare(SymfonyStyle $io): int
    {
        [$token, $hash] = $this->tokenService->prepare();

        $io->writeln('Token, for the operator of the game server only:');
        $io->newLine();
        $io->writeln($token);
        $io->newLine();
        $io->writeln('Hash, to keep until the server is on this website:');
        $io->newLine();
        $io->writeln(self::HASH_PREFIX . $hash);
        $io->newLine();
        $io->note('Copy both now: nothing is stored. Later: app:server:token <server> --hash=<hash>');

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
