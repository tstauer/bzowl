<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\TeamEntity;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A team was deactivated and saved: it has no members and no captain any more.
 * Listeners tidy up what the team leaves behind, such as its open invitations.
 */
final readonly class TeamDeactivatedEvent
{
    public function __construct(
        public TeamEntity $team,
        public UserInterface $deactivatedBy,
    ) {
    }
}
