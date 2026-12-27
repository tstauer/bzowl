<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\UserRepository;

/**
 * The team names the old game server plugin shows next to the players.
 */
final readonly class MatchApiV0TeamNames
{
    public function __construct(
        private UserRepository $userRepository,
        private MatchApiTeams $teams,
    ) {
    }

    /**
     * @return array{bzid: string, team: string} an empty name for a player without a team:
     *                                           the plugin then forgets the one it knew
     */
    public function ofPlayer(string $bzid): array
    {
        if (preg_match('/^\d{1,50}\z/', $bzid) !== 1) {
            return ['bzid' => '', 'team' => ''];
        }

        $team = $this->userRepository->findOneBy(['bzbbId' => $bzid])?->team;

        return ['bzid' => $bzid, 'team' => $team === null || $team->isDeactivated ? '' : $team->name];
    }

    /**
     * @return list<array{team: string, members: string}>
     */
    public function ofAllTeams(): array
    {
        return array_map(static fn(array $team): array => [
            'team' => $team['team_name'],
            'members' => implode(',', array_column($team['players'], 'bzid')),
        ], $this->teams->all());
    }
}
