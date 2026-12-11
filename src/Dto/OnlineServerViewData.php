<?php

declare(strict_types=1);

namespace App\Dto;

/** A tracked game server in "Online now": its count and who plays there. */
final readonly class OnlineServerViewData
{
    /** @param list<OnlineServerPlayerViewData> $players league players first */
    public function __construct(
        public string $name,
        public string $address,
        public int $count,
        public array $players,
    ) {
    }
}
