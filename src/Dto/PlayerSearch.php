<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\UserEntity;
use App\Enum\PlayerGroupEnum;
use App\Service\NameFolding;

/**
 * What the player list is searched for (design/daylight README "Players: the
 * search"): a part of the callsign or of the team's name, or a whole BZID.
 */
final readonly class PlayerSearch
{
    public string $text;

    public function __construct(string $text = '', public PlayerGroupEnum $group = PlayerGroupEnum::ALL)
    {
        $this->text = mb_check_encoding($text, 'UTF-8') ? trim($text) : '';
    }

    /** Without anything asked, the page is the whole list with "Online now". */
    public function isActive(): bool
    {
        return $this->text !== '' || $this->group !== PlayerGroupEnum::ALL;
    }

    public function matches(UserEntity $player): bool
    {
        $inGroup = match ($this->group) {
            PlayerGroupEnum::ALL => true,
            PlayerGroupEnum::ON_TEAM => $player->team !== null,
            PlayerGroupEnum::WITHOUT_TEAM => $player->team === null,
        };
        if (!$inGroup || $this->text === '') {
            return $inGroup;
        }

        return NameFolding::contains((string) $player->username, $this->text)
            || NameFolding::contains((string) $player->team?->name, $this->text)
            || $this->isBzid($player->bzbbId);
    }

    /** Only the whole number: a part of it would find strangers for every "12". */
    public function isBzid(?string $bzid): bool
    {
        return $bzid !== null && $bzid === $this->text;
    }

    /** @return array<string, string> for links to the same search */
    public function parameters(): array
    {
        return array_filter([
            'q' => $this->text,
            'show' => $this->group === PlayerGroupEnum::ALL ? '' : $this->group->value,
        ], static fn(string $value): bool => $value !== '');
    }
}
