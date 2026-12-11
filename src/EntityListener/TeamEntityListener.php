<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\TeamEntity;
use App\Service\TeamDescriptionRenderer;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: TeamEntity::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'preUpdate', entity: TeamEntity::class)]
final readonly class TeamEntityListener
{
    public function __construct(
        private TeamDescriptionRenderer $renderer,
    ) {
    }

    public function prePersist(TeamEntity $team): void
    {
        $this->updateDescription($team);
    }

    public function preUpdate(TeamEntity $team): void
    {
        $this->updateDescription($team);
    }

    private function updateDescription(TeamEntity $team): void
    {
        $team->description = $this->renderer->render($team->rawDescription);
    }
}
