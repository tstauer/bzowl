<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

/**
 * A player as the game server knows them.
 */
final readonly class PlayerData
{
    /**
     * @param string $bzid     the player's BZID, the same one the website stores at login
     * @param string $callsign the name in the game; only used in messages, empty when not sent
     */
    public function __construct(
        public string $bzid,
        public string $callsign,
    ) {
    }

    /**
     * How to name the player in a message: by callsign, or by BZID without one.
     */
    public function label(): string
    {
        return $this->callsign !== '' ? $this->callsign : 'BZID ' . $this->bzid;
    }
}
