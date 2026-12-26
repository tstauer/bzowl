<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TeamEntity;
use App\Repository\UserRepository;

/**
 * The team names the old game server plugin shows next to the players.
 */
final readonly class MatchApiV0TeamNames
{
    public function __construct(
        private UserRepository $userRepository,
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

        return ['bzid' => $bzid, 'team' => $this->isShown($team) ? $team->name : ''];
    }

    /**
     * @return list<array{team: string, members: string}>
     */
    public function ofAllTeams(): array
    {
        $names = [];
        $bzids = [];
        foreach ($this->userRepository->findActiveWithTeam() as $user) {
            if ($this->isShown($user->team) && $user->bzbbId !== null) {
                $names[$user->team->id] = $user->team->name;
                $bzids[$user->team->id][] = $user->bzbbId;
            }
        }

        // Two arrays: array_map() returns a list then, and a list is an array in JSON.
        return array_map(
            static fn(string $name, array $members): array => ['team' => $name, 'members' => implode(',', $members)],
            $names,
            $bzids,
        );
    }

    /**
     * @phpstan-assert-if-true TeamEntity $team
     */
    private function isShown(?TeamEntity $team): bool
    {
        return $team !== null && !$team->isDeactivated;
    }
}
