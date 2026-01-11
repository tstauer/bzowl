<?php

namespace App\EntityListener;

use App\Entity\TeamEntity;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Parsedown;

#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: TeamEntity::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'preUpdate', entity: TeamEntity::class)]
final readonly class TeamEntityListener
{
    public function __construct(
        private Parsedown $parsedown,
    ) {
        // Recommended for user input
        $this->parsedown->setSafeMode(true);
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
        // Only parse if rawDescription has content
        if (!empty($team->rawDescription)) {
            $team->description = $this->parsedown->text($team->rawDescription);
        } else {
            $team->description = '';
        }
    }
}
