<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Service\MatchHeadline;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * match_headline(results): the match page's result as a sentence, safe HTML
 * (App\Service\MatchHeadline); null for fewer than two teams.
 */
final class MatchHeadlineExtension extends AbstractExtension
{
    public function __construct(
        private readonly MatchHeadline $headline,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('match_headline', $this->headline->html(...), ['is_safe' => ['html']]),
        ];
    }
}
