<?php

namespace App\Service;

use App\Dto\TeamMemberViewData;
use App\Dto\TeamViewData;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class TeamService
{
    private const int ACTIVITY_BASELINE_MINUTES = 15;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private MatchResultRepository $matchResultRepository,
        private TeamRepository $repository,
        private Security $security,
    ) {
    }

    public function createTeam(UserInterface $user, TeamEntity $teamEntity): void
    {
        if ($teamEntity->owner === $user) {
            $user->team = $teamEntity;
        }

        $this->entityManager->persist($teamEntity);
        $this->entityManager->flush();
        $this->logger->info('Team created: {teamName}', [
            'teamName' => $teamEntity->name,
            'userName' => $user->getUserIdentifier(),
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);
    }


    public function updateTeam(UserInterface $user, TeamEntity $teamEntity): void
    {
        $this->entityManager->persist($teamEntity);
        $this->entityManager->flush();

        $this->logger->info('Team {teamName} updated', [
            'teamName' => $teamEntity->name,
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);
    }

    public function deleteTeam(UserInterface $user, TeamEntity $teamEntity): void
    {
        // remove all users from the team
        foreach ($teamEntity->members as $member) {
            $member->team = null;
        }

        $this->logger->info('Team {teamName} deleted', [
            'teamName' => $teamEntity->name,
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);

        $this->entityManager->remove($teamEntity);
        $this->entityManager->flush();
    }

    /**
     * Computes the activity score for a team.
     *
     * Activity is weighted by match duration:
     * - 15 minutes = 1 point (baseline)
     * - 30 minutes = 2 points
     * - etc.
     *
     * @return float Activity points (not normalized by days)
     */
    private function computeActivity(TeamEntity $teamEntity): float
    {
        $timeframe = new DateInterval('P45D');
        $recentMatchResults = $this->matchResultRepository->getRecentMatches($teamEntity->id, $timeframe);

        $activityPoints = 0.0;
        foreach ($recentMatchResults as $matchResult) {
            $match = $matchResult->match;
            // this should never happen, add it for type safety
            if (!$match) {
                continue;
            }

            $now = new DateTimeImmutable();
            $end = $now->add($match->duration);
            $durationInMinutes = $now->diff($end)->i;

            $activityPoints += $durationInMinutes / self::ACTIVITY_BASELINE_MINUTES;
        }

        return $activityPoints;
    }

    public function getViewData(TeamEntity $teamEntity, bool $includeRoster): TeamViewData
    {
        $members = null;
        if ($includeRoster) {
            $members = [];
            foreach ($teamEntity->members as $member) {
                $members[] = new TeamMemberViewData(
                    $member->id,
                    $member->username,
                    $member === $teamEntity->owner,
                );
            }
        }

        return new TeamViewData(
            $teamEntity->id,
            $teamEntity->name,
            $this->computeActivity($teamEntity),
            $teamEntity->score,
            $teamEntity->members->count(),
            $teamEntity->owner?->username,
            $teamEntity->logoUrl,
            $teamEntity->description,
            $members,
            $teamEntity->isPubliclyJoinable,
            $this->security->isGranted(PermissionEnum::TEAM_EDIT->value, $teamEntity),
            $this->security->isGranted(PermissionEnum::TEAM_DELETE->value, $teamEntity),
        );
    }

    public function getListViewData(): array
    {
        $teams = $this->repository->findAllActive();

        return array_map(
            fn(TeamEntity $team) => $this->getViewData($team, false),
            $teams
        );
    }

}
