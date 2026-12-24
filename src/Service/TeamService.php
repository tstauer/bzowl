<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\InvitationAcceptHintViewData;
use App\Dto\TeamDeactivationRecordViewData;
use App\Dto\TeamListEntryViewData;
use App\Dto\TeamListTeamViewData;
use App\Dto\TeamListViewData;
use App\Dto\TeamMemberViewData;
use App\Dto\TeamViewData;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationAcceptHintEnum;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Event\TeamCaptainChangedEvent;
use App\Event\TeamDeactivatedEvent;
use App\Event\TeamMemberRemovedEvent;
use App\Repository\MatchResultRepository;
use App\Repository\TeamInvitationRepository;
use App\Repository\TeamRepository;
use App\Repository\UserPresenceRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class TeamService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private EloCalculator $eloCalculator,
        private MatchResultRepository $matchResultRepository,
        private TeamRepository $repository,
        private Security $security,
        private EventDispatcherInterface $eventDispatcher,
        private UserPresenceRepository $presenceRepository,
        private ActivityScore $activityScore = new ActivityScore(),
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
        $this->entityManager->wrapInTransaction(function () use ($teamEntity, $user): void {
            // Accepting an invitation locks the same row. Reloading under the
            // lock also picks up a player who joined a moment ago, so they
            // leave with everybody else instead of staying on a dead team.
            $this->entityManager->refresh($teamEntity, LockMode::PESSIMISTIC_WRITE);
            // For the team's page: when, by whom, and how many left.
            $teamEntity->deactivatedAt = new DateTimeImmutable();
            $teamEntity->deactivatedBy = $user instanceof UserEntity ? $user : null;
            $teamEntity->deactivatedByCaptain = $user instanceof UserEntity && $teamEntity->owner === $user;
            $teamEntity->deactivatedMemberCount = $teamEntity->members->count();
            $this->clearMembership($teamEntity);
            $teamEntity->isDeactivated = true;
        });

        $this->logger->notice('Team {teamName} deactivated', [
            'teamName' => $teamEntity->name,
            'userId' => $user instanceof UserEntity ? $user->id : null,
        ]);

        $this->eventDispatcher->dispatch(new TeamDeactivatedEvent($teamEntity, $user));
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

    /**
     * @throws AccessDeniedException when the player may no longer join, for
     *                               example because they joined another team
     *                               since the page asked
     */
    public function joinTeam(UserEntity $user, TeamEntity $teamEntity): void
    {
        $refusal = $this->entityManager->wrapInTransaction(function () use ($user, $teamEntity): ?AccessDeniedException {
            // Accepting an invitation locks the team and then the player, in
            // this order too, so the two never wait for each other in a
            // circle. Under the locks the voter answers again: the player may
            // have joined another team since the page asked.
            $this->entityManager->refresh($teamEntity, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);

            // Returned, not thrown: Doctrine closes the entity manager when
            // the transaction throws.
            $decision = new AccessDecision();
            if (!$this->security->isGrantedForUser($user, PermissionEnum::TEAM_JOIN->value, $teamEntity, $decision)) {
                return new AccessDeniedException($decision->getMessage());
            }

            // Joining through the team's open invitation is accepting it, so
            // it must not stay open with an Accept that leads nowhere.
            /** @var TeamInvitationRepository $invitationRepository */
            $invitationRepository = $this->entityManager->getRepository(TeamInvitationEntity::class);
            $invitation = $invitationRepository->findPendingInvitation($teamEntity, $user);
            if ($invitation !== null) {
                $invitation->status = InvitationStatusEnum::ACCEPTED;
                $invitation->respondedAt = new DateTimeImmutable();
            }

            $user->team = $teamEntity;
            if (!$teamEntity->members->contains($user)) {
                $teamEntity->members->add($user);
            }

            return null;
        });

        if ($refusal !== null) {
            throw $refusal;
        }

        $this->logger->info('User {userName} joined team {teamName}', [
            'userName' => $user->getUserIdentifier(),
            'userId' => $user->id,
            'teamName' => $teamEntity->name,
            'teamId' => $teamEntity->id,
        ]);
    }

    public function leaveTeam(UserEntity $user, TeamEntity $teamEntity): void
    {
        // Off the member list first: if the list is not loaded yet, reading
        // it loads it from the database and puts the player back on the team.
        $teamEntity->members->removeElement($user);
        $user->team = null;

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

        // Off the member list first, as in leaveTeam().
        $teamEntity->members->removeElement($member);
        $member->team = null;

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
        $teamEntity->deactivatedAt = null;
        $teamEntity->deactivatedBy = null;
        $teamEntity->deactivatedByCaptain = false;
        $teamEntity->deactivatedMemberCount = null;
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
     * Current activity only, so a team that stopped playing drops out of the
     * active list while the league still sees recent regulars.
     */
    private function computeActivity(TeamEntity $teamEntity): float
    {
        $recentMatchResults = $this->matchResultRepository->getRecentMatches($teamEntity->id, new DateInterval(ActivityScore::RECENT_WINDOW));

        $durations = [];
        foreach ($recentMatchResults as $matchResult) {
            // A result row always belongs to a match; the check only satisfies the nullable mapping.
            if ($matchResult->match !== null) {
                $durations[] = $matchResult->match->duration;
            }
        }

        return $this->activityScore->totalFor($durations);
    }

    public function getViewData(TeamEntity $teamEntity, bool $includeRoster): TeamViewData
    {
        $members = null;
        if ($includeRoster) {
            $members = [];
            $canRemoveMembers = $this->security->isGranted(PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value, $teamEntity);
            $seen = $this->presenceRepository->lastSeen($teamEntity->members);
            foreach ($teamEntity->members as $member) {
                $isOwner = $member === $teamEntity->owner;
                $members[] = new TeamMemberViewData(
                    $member->id,
                    $member->username,
                    $isOwner,
                    $member->country,
                    $seen[$member->id] ?? null,
                    $canRemoveMembers && !$isOwner,
                    $member->avatarFilename,
                );
            }
            // The captain first, the others in the team's order (usort is stable).
            usort($members, static fn(TeamMemberViewData $a, TeamMemberViewData $b): int => $b->isOwner <=> $a->isOwner);
        }

        // A deactivated team has no captain by design (deactivateTeam).
        if (!$teamEntity->owner && !$teamEntity->isDeactivated) {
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
            $teamEntity->isDeactivated,
            $teamEntity->isDeactivated && $teamEntity->deactivatedAt !== null
                ? new TeamDeactivationRecordViewData(
                    $teamEntity->deactivatedAt,
                    $teamEntity->deactivatedBy?->id,
                    $teamEntity->deactivatedBy?->username,
                    $teamEntity->deactivatedByCaptain,
                    (int) $teamEntity->deactivatedMemberCount,
                )
                : null,
        );
    }

    /**
     * Teams that are not deactivated, split as the team list's tabs show them:
     * active ones (played or founded in the recent window) ranked by rating,
     * the others by their latest match, never played last.
     */
    public function getListViewData(DateTimeImmutable $now = new DateTimeImmutable()): TeamListViewData
    {
        $teams = $this->repository->findAllNotDeactivated();
        $ratings = $this->matchResultRepository->findLatestRatingsPerTeam();
        $lastMatches = $this->matchResultRepository->findLastMatchTimesPerTeam();
        $durations = $this->matchResultRepository->findDurationsPerTeamSince($this->activityScore->recentSince($now));
        $memberCounts = $this->repository->countMembersPerTeam();

        $active = [];
        $inactive = [];
        foreach ($teams as $team) {
            $entry = new TeamListEntryViewData(
                new TeamListTeamViewData(
                    $team->id,
                    $team->name,
                    $ratings[$team->id] ?? $this->eloCalculator->getDefaultRating(),
                    $this->activityScore->totalFor($durations[$team->id] ?? []),
                    $memberCounts[$team->id] ?? 0,
                ),
                $lastMatches[$team->id] ?? null,
                $team->created,
            );
            if ($this->activityScore->isCurrent($entry->lastMatchAt, $entry->foundedAt, $now)) {
                $active[] = $entry;
            } else {
                $inactive[] = $entry;
            }
        }

        // Both sorts are stable, so ties keep the alphabetical order of the repository.
        usort($active, static fn(TeamListEntryViewData $a, TeamListEntryViewData $b): int => $b->team->score <=> $a->team->score);
        // Equal ratings share a place, as on the team page (TeamFormService::rank).
        foreach ($active as $i => $entry) {
            $rank = $i > 0 && $active[$i - 1]->team->score === $entry->team->score ? $active[$i - 1]->rank : $i + 1;
            $active[$i] = new TeamListEntryViewData($entry->team, $entry->lastMatchAt, $entry->foundedAt, $rank);
        }
        usort($inactive, self::mostRecentMatchFirst(...));

        return new TeamListViewData($active, $inactive);
    }

    /**
     * Deactivated teams for their own list, most recent match first, never
     * played last, as the Inactive tab.
     *
     * @return list<TeamListEntryViewData>
     */
    public function getDeactivatedListViewData(): array
    {
        $ratings = $this->matchResultRepository->findLatestRatingsPerTeam();
        $lastMatches = $this->matchResultRepository->findLastMatchTimesPerTeam();
        $entries = array_map(
            fn(TeamEntity $team): TeamListEntryViewData => new TeamListEntryViewData(
                new TeamListTeamViewData(
                    $team->id,
                    $team->name,
                    $ratings[$team->id] ?? $this->eloCalculator->getDefaultRating(),
                    deactivatedAt: $team->deactivatedAt,
                ),
                $lastMatches[$team->id] ?? null,
                $team->created,
            ),
            $this->repository->findAllDeactivated(),
        );
        usort($entries, self::mostRecentMatchFirst(...));

        return $entries;
    }

    public function countDeactivatedTeams(): int
    {
        return $this->repository->countDeactivated();
    }

    private static function mostRecentMatchFirst(TeamListEntryViewData $a, TeamListEntryViewData $b): int
    {
        return match (true) {
            $a->lastMatchAt === null || $b->lastMatchAt === null => ($a->lastMatchAt === null) <=> ($b->lastMatchAt === null),
            default => $b->lastMatchAt <=> $a->lastMatchAt,
        };
    }

    /**
     * The way off the player's own team before they can accept an invitation,
     * for the logged-in player; null without a team. A member leaves; a
     * captain with members hands over first; the only member deletes the
     * team, or deactivates it once it has matches, as the team page decides.
     */
    public function getInvitationAcceptHint(UserEntity $user): ?InvitationAcceptHintViewData
    {
        $team = $user->team;
        if ($team === null) {
            return null;
        }

        [$way, $permission] = match (true) {
            $this->security->isGranted(PermissionEnum::TEAM_LEAVE->value, $team) => [InvitationAcceptHintEnum::LEAVE, null],
            $team->members->count() > 1 => [InvitationAcceptHintEnum::HAND_OVER, PermissionEnum::TEAM_CAPTAIN_EDIT],
            $this->hasMatches($team) => [InvitationAcceptHintEnum::DEACTIVATE, PermissionEnum::TEAM_CAPTAIN_DEACTIVATE],
            default => [InvitationAcceptHintEnum::DELETE, PermissionEnum::TEAM_CAPTAIN_DELETE],
        };

        return new InvitationAcceptHintViewData(
            (int) $team->id,
            (string) $team->name,
            $way,
            $permission === null || $this->security->isGranted($permission->value, $team),
        );
    }

    public function hasMatches(TeamEntity $teamEntity): bool
    {
        if (!$teamEntity->id) {
            return false;
        }

        return $this->matchResultRepository->hasTeamMatches($teamEntity->id);
    }

}
