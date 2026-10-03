<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\TeamMemberViewData;
use App\Dto\TeamViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Event\TeamCaptainChangedEvent;
use App\Event\TeamMemberRemovedEvent;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class TeamService
{
    private const int ACTIVITY_BASELINE_MINUTES = 15;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private EloCalculator $eloCalculator,
        private MatchResultRepository $matchResultRepository,
        private TeamRepository $repository,
        private Security $security,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function createTeam(UserInterface $user, TeamEntity $teamEntity): void
    {
        if ($teamEntity->owner instanceof UserEntity) {
            $teamEntity->owner->team = $teamEntity;
        }

        $this->entityManager->persist($teamEntity);
        $this->entityManager->flush();
        $this->logger->info('Team created: {teamName}', [
            'teamName' => $teamEntity->name,
            'userName' => $user->getUserIdentifier(),
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);
    }


    /**
     * @param UserEntity|null $previousCaptain the captain before the edit form was submitted
     */
    public function updateTeam(UserInterface $user, TeamEntity $teamEntity, ?UserEntity $previousCaptain = null): void
    {
        $this->entityManager->persist($teamEntity);
        $this->entityManager->flush();

        $this->logger->info('Team {teamName} updated', [
            'teamName' => $teamEntity->name,
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);

        $newCaptain = $teamEntity->owner;
        if (!$previousCaptain || !$newCaptain || $newCaptain->id === $previousCaptain->id || !$user instanceof UserEntity) {
            return;
        }

        $this->logger->notice('Captain of team {teamName} changed from {previousCaptainName} to {newCaptainName} by {actorName}', [
            'teamName' => $teamEntity->name,
            'teamId' => $teamEntity->id,
            'previousCaptainName' => $previousCaptain->getUserIdentifier(),
            'previousCaptainId' => $previousCaptain->id,
            'newCaptainName' => $newCaptain->getUserIdentifier(),
            'newCaptainId' => $newCaptain->id,
            'actorName' => $user->getUserIdentifier(),
            'actorId' => $user->id,
        ]);

        $this->eventDispatcher->dispatch(new TeamCaptainChangedEvent($teamEntity, $newCaptain, $previousCaptain, $user));
    }

    public function deactivateTeam(UserInterface $user, TeamEntity $teamEntity): void
    {
        $this->clearMembership($teamEntity);
        $teamEntity->isDeactivated = true;
        $this->entityManager->flush();

        $this->logger->notice('Team {teamName} deactivated', [
            'teamName' => $teamEntity->name,
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);
    }

    public function deleteTeam(UserInterface $user, TeamEntity $teamEntity): void
    {
        if ($this->hasMatches($teamEntity)) {
            throw new LogicException('Teams with match history must be deactivated instead of deleted.');
        }

        $this->clearMembership($teamEntity);
        $this->entityManager->remove($teamEntity);
        $this->entityManager->flush();

        $this->logger->notice('Team {teamName} deleted by {userName}', [
            'teamName' => $teamEntity->name,
            'userId' => $user instanceof UserEntity ? $user->id : null,
            'userName' => $user->getUserIdentifier(),
        ]);
    }

    public function joinTeam(UserEntity $user, TeamEntity $teamEntity): void
    {
        $user->team = $teamEntity;
        if (!$teamEntity->members->contains($user)) {
            $teamEntity->members->add($user);
        }

        $this->entityManager->flush();
        $this->logger->info('User {userName} joined team {teamName}', [
            'userName' => $user->getUserIdentifier(),
            'userId' => $user->id,
            'teamName' => $teamEntity->name,
            'teamId' => $teamEntity->id,
        ]);
    }

    public function leaveTeam(UserEntity $user, TeamEntity $teamEntity): void
    {
        $user->team = null;
        $teamEntity->members->removeElement($user);

        $this->entityManager->flush();
        $this->logger->info('User {userName} left team {teamName}', [
            'userName' => $user->getUserIdentifier(),
            'userId' => $user->id,
            'teamName' => $teamEntity->name,
            'teamId' => $teamEntity->id,
        ]);
    }

    public function removeMember(UserEntity $actor, TeamEntity $teamEntity, UserEntity $member): void
    {
        if (!$member->isMember($teamEntity)) {
            throw new LogicException('Only members of the team can be removed from it.');
        }
        if ($member->isTeamOwner($teamEntity)) {
            throw new LogicException('The team captain cannot be removed from the team.');
        }

        $member->team = null;
        $teamEntity->members->removeElement($member);

        $this->entityManager->flush();
        $this->logger->notice('User {userName} removed from team {teamName} by {actorName}', [
            'userName' => $member->getUserIdentifier(),
            'userId' => $member->id,
            'teamName' => $teamEntity->name,
            'teamId' => $teamEntity->id,
            'actorName' => $actor->getUserIdentifier(),
            'actorId' => $actor->id,
        ]);

        $this->eventDispatcher->dispatch(new TeamMemberRemovedEvent($teamEntity, $member, $actor));
    }

    public function reactivateTeam(UserEntity $actor, TeamEntity $teamEntity, UserEntity $newOwner): void
    {
        if (!$teamEntity->isDeactivated) {
            throw new LogicException('Only deactivated teams can be reactivated.');
        }
        if ($newOwner->team) {
            throw new LogicException('Selected owner must be teamless.');
        }

        $teamEntity->isDeactivated = false;
        $teamEntity->owner = $newOwner;
        $newOwner->team = $teamEntity;
        if (!$teamEntity->members->contains($newOwner)) {
            $teamEntity->members->add($newOwner);
        }

        $this->entityManager->flush();
        $this->logger->notice('Team {teamName} reactivated', [
            'teamName' => $teamEntity->name,
            'teamId' => $teamEntity->id,
            'userName' => $actor->getUserIdentifier(),
            'userId' => $actor->id,
            'ownerName' => $newOwner->getUserIdentifier(),
            'ownerId' => $newOwner->id,
        ]);
    }

    private function clearMembership(TeamEntity $teamEntity): void
    {
        foreach ($teamEntity->members->toArray() as $member) {
            $member->team = null;
            $teamEntity->members->removeElement($member);
        }

        $teamEntity->owner = null;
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
            // the match field is nullable, add this check to quell the type warning
            if (!$match) {
                continue;
            }

            $now = new DateTimeImmutable();
            $end = $now->add($match->duration);
            // Count the full time span. The interval's minute field alone leaves out
            // the hours, e.g. 30 instead of 90 for a match of 1 hour 30 minutes.
            $durationInMinutes = ($end->getTimestamp() - $now->getTimestamp()) / 60;

            $activityPoints += $durationInMinutes / self::ACTIVITY_BASELINE_MINUTES;
        }

        return $activityPoints;
    }

    public function getViewData(TeamEntity $teamEntity, bool $includeRoster): TeamViewData
    {
        $members = null;
        if ($includeRoster) {
            $members = [];
            $canRemoveMembers = $this->security->isGranted(PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value, $teamEntity);
            foreach ($teamEntity->members as $member) {
                $isOwner = $member === $teamEntity->owner;
                $members[] = new TeamMemberViewData(
                    $member->id,
                    $member->username,
                    $isOwner,
                    $member->country,
                    $member->lastLoginAt,
                    $canRemoveMembers && !$isOwner,
                );
            }
        }

        if (!$teamEntity->owner) {
            $this->logger->error('Team {teamId} has no owner', [
                'teamId' => $teamEntity->id,
            ]);
        }

        $score = $teamEntity->id !== null
            ? $this->matchResultRepository->findLatestRatingForTeam($teamEntity->id)
            : null;

        return $this->buildViewData($teamEntity, $members, $score);
    }

    /**
     * @param list<TeamMemberViewData>|null $members
     */
    private function buildViewData(TeamEntity $teamEntity, ?array $members, ?int $latestRating): TeamViewData
    {
        // The displayed score is derived from the match history (the source of
        // truth), never from the denormalized TeamEntity::$score column.
        $score = $latestRating ?? $this->eloCalculator->getDefaultRating();

        return new TeamViewData(
            $teamEntity->id,
            $teamEntity->name,
            $this->computeActivity($teamEntity),
            $score,
            $teamEntity->members->count(),
            $teamEntity->owner?->username ?? 'team with no owner',
            $teamEntity->logoUrl,
            $teamEntity->avatarFilename,
            $teamEntity->description,
            $members,
            $teamEntity->isPubliclyJoinable,
            $this->hasMatches($teamEntity),
            $this->security->isGranted(PermissionEnum::TEAM_CAPTAIN_EDIT->value, $teamEntity),
            $this->security->isGranted(PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value, $teamEntity),
            $this->security->isGranted(PermissionEnum::TEAM_CAPTAIN_DELETE->value, $teamEntity),
        );
    }

    public function getListViewData(): array
    {
        $teams = $this->repository->findAllActive();
        $ratings = $this->matchResultRepository->findLatestRatingsPerTeam();

        $list = array_map(
            fn(TeamEntity $team) => $this->buildViewData($team, null, $ratings[$team->id] ?? null),
            $teams
        );

        // The league table is ordered by current rating; usort is stable, so teams
        // with equal ratings keep the alphabetical base order from the repository.
        usort($list, static fn(TeamViewData $a, TeamViewData $b): int => $b->score <=> $a->score);

        return $list;
    }

    public function hasDeactivatedTeams(): bool
    {
        return $this->repository->hasDeactivatedTeams();
    }

    public function hasMatches(TeamEntity $teamEntity): bool
    {
        if (!$teamEntity->id) {
            return false;
        }

        return $this->matchResultRepository->hasTeamMatches($teamEntity->id);
    }

}
