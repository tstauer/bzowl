<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * "Online now", each player once: the game servers with who plays there, then
 * the players only on this website. Without servers (the viewer may not see
 * the tracker, or it has none) the website list is everyone online.
 */
final readonly class OnlineNowViewData
{
    /**
     * @param list<OnlineServerViewData> $servers
     * @param list<UserViewData>         $websiteOnly
     * @param int|null                   $updatedMinutesAgo the newest answer of a game server; null while none answers
     * @param bool                       $closed      every group closed behind its button (a busy evening)
     */
    public function __construct(
        public array $servers,
        public array $websiteOnly,
        public ?int $updatedMinutesAgo,
        public bool $closed = false,
    ) {
    }
}
