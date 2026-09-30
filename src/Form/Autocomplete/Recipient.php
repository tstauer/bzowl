<?php

declare(strict_types=1);

namespace App\Form\Autocomplete;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A message recipient in the "To" picker is a player or a team. The picker
 * tells them apart by their value: "player:12" or "team:3".
 */
final class Recipient
{
    public const KIND_PLAYER = 'player';
    public const KIND_TEAM = 'team';

    public static function value(UserEntity|TeamEntity $recipient): string
    {
        return self::kind($recipient) . ':' . $recipient->id;
    }

    /**
     * @return 'player'|'team'
     */
    public static function kind(UserEntity|TeamEntity $recipient): string
    {
        return $recipient instanceof UserEntity ? self::KIND_PLAYER : self::KIND_TEAM;
    }

    public static function name(UserEntity|TeamEntity $recipient): string
    {
        return $recipient instanceof UserEntity ? (string) $recipient->username : $recipient->name;
    }

    /**
     * The grey line under a name: the player's team, or the team's size.
     */
    public static function meta(UserEntity|TeamEntity $recipient, TranslatorInterface $translator): string
    {
        if ($recipient instanceof UserEntity) {
            return $recipient->team?->name ?? $translator->trans('picker.player.no_team');
        }

        return $translator->trans('picker.team.members', ['count' => $recipient->members->count()]);
    }

    /**
     * Splits "player:12" into its kind and id; anything else gives null.
     *
     * @return array{0: 'player'|'team', 1: int}|null
     */
    public static function parse(string $value): ?array
    {
        if (preg_match('/^(player|team):([1-9][0-9]*)$/', $value, $match) !== 1) {
            return null;
        }

        /** @var 'player'|'team' $kind */
        $kind = $match[1];

        return [$kind, (int) $match[2]];
    }
}
