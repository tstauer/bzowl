<?php

declare(strict_types=1);

namespace App\Service;

/**
 * League rules the match API tells a game server. Wired from container
 * parameters (see config/services.yaml), so a league can set them without
 * touching code.
 *
 * The rules live on the website and nowhere else: a game server asks for them
 * with every lineup check, so a server with an old setting cannot report
 * matches the league does not accept.
 */
final readonly class MatchApiRules
{
    /**
     * @param int $minDurationSeconds the shortest match that counts, for official and for fun
     *                                matches alike. The default is 15 minutes, the shortest
     *                                duration a referee can enter; shorter matches would bring
     *                                many 0:0 results, because not enough happened to score.
     */
    public function __construct(
        public int $minDurationSeconds = 900,
    ) {
    }

    /**
     * The rules as the lineup answer carries them.
     *
     * @return array{min_duration_seconds: int}
     */
    public function toArray(): array
    {
        return ['min_duration_seconds' => $this->minDurationSeconds];
    }
}
