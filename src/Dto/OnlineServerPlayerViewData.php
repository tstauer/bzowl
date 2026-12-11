<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A player a game server reports, by callsign: the league account of that
 * name, if there is one (docs/domain/servers.md "Business rules").
 */
final readonly class OnlineServerPlayerViewData
{
    public function __construct(
        public string $callsign,
        public ?UserViewData $user,
        public bool $onWebsite,
    ) {
    }
}
