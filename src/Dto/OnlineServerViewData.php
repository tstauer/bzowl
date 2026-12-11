<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A tracked game server in "Online now": its count and who plays there, or,
 * when it has not answered for a while, how long it has been silent.
 */
final readonly class OnlineServerViewData
{
    /**
     * @param list<OnlineServerPlayerViewData> $players      league players first; none while silent
     * @param int|null                         $silentMinutes since the last answer; null while it answers
     */
    public function __construct(
        public string $name,
        public string $address,
        public int $count,
        public array $players,
        public ?int $silentMinutes = null,
    ) {
    }
}
