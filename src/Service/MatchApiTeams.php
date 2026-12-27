<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\TeamRepository;

/**
 * The league teams with their players, for the names a game server shows next to them.
 */
final readonly class MatchApiTeams
{
    public function __construct(
        private TeamRepository $teamRepository,
    ) {
    }

    /**
     * @return list<array{team_id: int, team_name: string, players: list<array{bzid: string}>}>
     */
    public function all(): array
    {
        $teams = [];
        foreach ($this->teamRepository->findPlayersOfActiveTeams() as $row) {
            $teams[$row['teamId']] ??= ['team_id' => $row['teamId'], 'team_name' => $row['teamName'], 'players' => []];
            $teams[$row['teamId']]['players'][] = ['bzid' => $row['bzid']];
        }

        return array_values($teams);
    }
}
