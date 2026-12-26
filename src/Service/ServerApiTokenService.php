<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ServerApiTokenEntity;
use App\Entity\ServerEntity;
use App\Repository\ServerApiTokenRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Issues, checks, and revokes the token a game server sends to the match API.
 *
 * The token is 32 random bytes, far too many to guess. That is why a plain
 * SHA-256 is enough to store it: a slow password hash only helps against
 * guessing short secrets, and it would cost time on every request.
 */
final readonly class ServerApiTokenService
{
    public function __construct(
        private ServerApiTokenRepository $tokenRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Gives the server a new token and returns it. This is the only moment the
     * token exists in clear text; a token the server had before stops working.
     */
    public function issue(ServerEntity $server): string
    {
        [$token, $hash] = $this->prepare();
        $this->accept($server, $hash);

        return $token;
    }

    /**
     * A token for a server the website does not know yet, and the hash to enter
     * with accept() once it does. Nothing is stored.
     *
     * @return array{string, string} the token and its hash
     */
    public function prepare(): array
    {
        $token = bin2hex(random_bytes(32));

        return [$token, $this->hash($token)];
    }

    /**
     * Lets the server in with the token this hash was made from; a token the
     * server had before stops working.
     */
    public function accept(ServerEntity $server, string $hash): void
    {
        $stored = $this->tokenRepository->findOneBy(['server' => $server]);
        if ($stored === null) {
            $this->entityManager->persist(new ServerApiTokenEntity($server, $hash));
        } else {
            $stored->tokenHash = $hash;
            // The date says since when the token that works now exists.
            $stored->createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        }
        $this->entityManager->flush();
    }

    /**
     * Takes the server's token away.
     *
     * @return bool false when the server had no token
     */
    public function revoke(ServerEntity $server): bool
    {
        $stored = $this->tokenRepository->findOneBy(['server' => $server]);
        if ($stored === null) {
            return false;
        }

        $this->entityManager->remove($stored);
        $this->entityManager->flush();

        return true;
    }

    public function hasToken(ServerEntity $server): bool
    {
        return $this->tokenRepository->count(['server' => $server]) > 0;
    }

    /**
     * The server a token belongs to, or null for a token nobody has.
     */
    public function findServer(string $token): ?ServerEntity
    {
        if ($token === '') {
            return null;
        }

        return $this->findServerByHash($this->hash($token));
    }

    public function findServerByHash(string $hash): ?ServerEntity
    {
        return $this->tokenRepository->findOneBy(['tokenHash' => $hash])?->server;
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
