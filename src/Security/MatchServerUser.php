<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ServerEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A game server that showed a valid token to the match API.
 *
 * Deliberately not a UserEntity: a game server is no player, has no session,
 * and gets none of the permissions people have. Code that asks for a logged-in
 * person (voters, the match audit listener) sees nobody.
 */
final readonly class MatchServerUser implements UserInterface
{
    public function __construct(
        public ServerEntity $server,
    ) {
    }

    public function getRoles(): array
    {
        return [PermissionEnum::ROLE_MATCH_SERVER->value];
    }

    public function getUserIdentifier(): string
    {
        return 'server:' . $this->server->id;
    }

    public function eraseCredentials(): void
    {
    }
}
