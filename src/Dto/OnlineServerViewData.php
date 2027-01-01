<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * A tracked game server in "Online now": its count and who plays there, or,
 * when it has not answered for a while, how long it has been silent.
 */
final readonly class OnlineServerViewData
{
    /**
     * @param list<OnlineServerPlayerViewData> $players      league players first; none while silent
     * @param DateTimeImmutable|null           $lastAnswer   of a silent server; null when it never answered
     * @param string|null                      $silentFor    how long ago that was, "5 h"
     */
    public function __construct(
        public string $name,
        public string $address,
        public int $count,
        public array $players,
        public bool $silent = false,
        public ?DateTimeImmutable $lastAnswer = null,
        public ?string $silentFor = null,
    ) {
    }
}
