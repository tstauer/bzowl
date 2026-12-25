<?php

declare(strict_types=1);

namespace App\Service;

use Parsedown;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * A team's description as its page shows it: Markdown to HTML, then
 * sanitized (no scripts, no outside pictures; nelmio_security.yaml adds the
 * CSP). Saving (TeamEntityListener) and the Edit page's preview share it, so
 * the preview never promises what saving does not keep.
 */
final readonly class TeamDescriptionRenderer
{
    public function __construct(
        private Parsedown $parsedown,
        // Named, else autowiring passes the default sanitizer.
        #[Target('app.team_description')]
        private HtmlSanitizerInterface $appTeamDescriptionSanitizer,
    ) {
    }

    /** '' for a text without content. */
    public function render(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        return $this->appTeamDescriptionSanitizer->sanitize($this->parsedown->text($markdown));
    }
}
