<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\TeamDeactivationViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MatchResultRepository;
use App\Repository\TeamInvitationRepository;

/**
 * Says what deactivating a team does (design/daylight page team-deactivate,
 * "What happens"), from what TeamService::deactivateTeam and the invitation
 * cleanup actually do.
 */
final readonly class TeamDeactivationService
{
    public function __construct(
        private MatchResultRepository $matchResultRepository,
        private TeamInvitationRepository $invitationRepository,
    ) {
    }

    public function getViewData(TeamEntity $team): TeamDeactivationViewData
    {
        $captain = $team->owner;
        $members = $team->members->toArray();
        usort($members, static fn(UserEntity $a, UserEntity $b): int => [$b === $captain, self::sortKey($a)] <=> [$a === $captain, self::sortKey($b)]);

        // Each player once, even with two open invitations.
        $invited = [];
        foreach ($this->invitationRepository->findPendingInvitationsForTeam($team) as $invitation) {
            $invited[(int) $invitation->invitedUser->id] = $invitation->invitedUser;
        }
        usort($invited, static fn(UserEntity $a, UserEntity $b): int => self::sortKey($a) <=> self::sortKey($b));

        return new TeamDeactivationViewData(
            array_map(self::player(...), $members),
            $captain?->username,
            $this->matchResultRepository->countTeamMatches((int) $team->id),
            array_map(self::player(...), $invited),
        );
    }

    private static function sortKey(UserEntity $player): string
    {
        return mb_strtolower((string) $player->username);
    }

    /** @return array{id: int, name: string} */
    private static function player(UserEntity $player): array
    {
        return ['id' => (int) $player->id, 'name' => (string) $player->username];
    }
}
