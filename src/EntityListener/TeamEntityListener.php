<?php

declare(strict_types=1);

namespace App\EntityListener;

use App\Entity\TeamEntity;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Parsedown;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: TeamEntity::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'preUpdate', entity: TeamEntity::class)]
final readonly class TeamEntityListener
{
    public function __construct(
        private Parsedown $parsedown,
        // Named, else autowiring passes the default sanitizer.
        #[Target('app.team_description')]
        private HtmlSanitizerInterface $appTeamDescriptionSanitizer,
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
        // Only parse if rawDescription has content
        if (!empty($team->rawDescription)) {
            // 1. Parse Markdown to HTML
            $html = $this->parsedown->text($team->rawDescription);

            // 2. Sanitize HTML output (removes dangerous attributes like onclick)
            $sanitized = $this->appTeamDescriptionSanitizer->sanitize($html);

            // 3. Set sanitized HTML as the description and apply CSP rules (nelmio_security.yaml)
            $team->description = $sanitized;
        } else {
            $team->description = '';
        }
    }
}
