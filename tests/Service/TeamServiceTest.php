<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Event\TeamCaptainChangedEvent;
use App\Event\TeamDeactivatedEvent;
use App\Event\TeamMemberRemovedEvent;
use App\Repository\MatchResultRepository;
use App\Repository\TeamInvitationRepository;
use App\Repository\TeamRepository;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\TeamService;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class TeamServiceTest extends TestCase
{
    public function testDeactivateTeamDissociatesMembersAndMarksDeactivated(): void
    {
        // 1. Mock dependencies
        $repository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);

        // 2. Setup Data
        $owner = new UserEntity();
        $team = new TeamEntity($owner);
        $member = new UserEntity();

        // Simulate relationship
        $member->team = $team;
        $team->members = new ArrayCollection([$member]);
        $team->owner = $owner;

        // Expectations
        $this->runsTransactions($entityManager);
        $entityManager->expects($this->never())
            ->method('remove');
        $entityManager->expects($this->once())
            ->method('flush');

        // 4. Execute
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $repository, $security, $this->createStub(EventDispatcherInterface::class), $this->createStub(UserPresenceRepository::class));
        $service->deactivateTeam($owner, $team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
        $this->assertTrue($team->isDeactivated, 'Team should be marked as deactivated');
        $this->assertNull($team->owner, 'Team should be owned by nobody after deactivation');
    }

    public function testDeactivateTeamDeteachesMembersAndAssignsSystemOwner(): void
    {
        // 1. Dependencies
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $teamRepository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);

        // 2. Setup Data
        $owner = new UserEntity();
        $team = new TeamEntity($owner);
        $member = new UserEntity();

        // Simulate relationship
        $member->team = $team;
        $team->members->add($member);
        $owner->team = $team;
        $team->members->add($owner);

        // Expectations
        $this->runsTransactions($entityManager);
        $entityManager->expects($this->once())
            ->method('flush');

        // 3. Service
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $teamRepository, $security, $this->createStub(EventDispatcherInterface::class), $this->createStub(UserPresenceRepository::class));

        // 4. Act
        $service->deactivateTeam($owner, $team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
        $this->assertNull($owner->team, 'Owner should be dissociated from the team');
        $this->assertTrue($team->isDeactivated, 'Team should be marked as deactivated');
        $this->assertNull($team->owner, 'Team should be owned by nobody after deactivation');
    }

    /**
     * Listeners such as the invitation cleanup react to the saved state, so
     * the event follows the save, as with the other team events.
     */
    public function testDeactivateTeamDispatchesTeamDeactivatedEventAfterSaving(): void
    {
        $captain = new UserEntity();
        $team = new TeamEntity($captain);
        $team->members->add($captain);
        $captain->team = $team;

        $steps = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $this->runsTransactions($entityManager);
        $entityManager->method('flush')->willReturnCallback(static function () use (&$steps): void {
            $steps[] = 'save';
        });
        $dispatched = null;
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(static function (object $event) use (&$steps, &$dispatched): object {
                $steps[] = 'event';
                $dispatched = $event;

                return $event;
            });

        $this->buildService(entityManager: $entityManager, eventDispatcher: $eventDispatcher)->deactivateTeam($captain, $team);

        $this->assertSame(['save', 'event'], $steps);
        $this->assertInstanceOf(TeamDeactivatedEvent::class, $dispatched);
        $this->assertSame($team, $dispatched->team);
        $this->assertSame($captain, $dispatched->deactivatedBy);
    }

    /**
     * Accepting an invitation locks the team row too. Whoever comes second
     * waits and then sees the other's change: a player who joined a moment
     * before is removed with everybody else, and an accept that comes after
     * sees the team deactivated.
     */
    public function testDeactivateTeamLocksAndReloadsTheTeamInsideTheTransaction(): void
    {
        $captain = new UserEntity();
        $team = new TeamEntity($captain);

        /** @var bool $inTransaction The stubbed transaction below switches it. */
        $inTransaction = false;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager, &$inTransaction): mixed {
                $inTransaction = true;
                $result = $func($entityManager);
                $entityManager->flush();
                $inTransaction = false;

                return $result;
            },
        );
        $entityManager->expects($this->once())
            ->method('refresh')
            ->with($team, LockMode::PESSIMISTIC_WRITE)
            ->willReturnCallback(function () use (&$inTransaction): void {
                $this->assertTrue($inTransaction, 'a row lock only holds inside a transaction');
            });

        $this->buildService(entityManager: $entityManager)->deactivateTeam($captain, $team);

        $this->assertTrue($team->isDeactivated);
    }

    /**
     * Accepting an invitation locks the team and then the player. Joining
     * locks them in the same order, so the two never wait for each other in
     * a circle, and asks the voter only under both locks.
     */
    public function testJoinTeamLocksTheTeamThenThePlayerAndAsksTheVoterUnderTheLocks(): void
    {
        $player = new UserEntity();
        $team = new TeamEntity(new UserEntity());

        /** @var bool $inTransaction The stubbed transaction below switches it. */
        $inTransaction = false;
        $steps = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager, &$inTransaction): mixed {
                $inTransaction = true;
                $result = $func($entityManager);
                $inTransaction = false;

                return $result;
            },
        );
        $entityManager->method('refresh')->willReturnCallback(
            function (object $entity, mixed $lockMode = null) use (&$inTransaction, &$steps): void {
                $this->assertTrue($inTransaction, 'a row lock only holds inside a transaction');
                $steps[] = [$entity, $lockMode];
            },
        );
        $entityManager->method('getRepository')->willReturn($this->createStub(TeamInvitationRepository::class));
        $security = $this->createStub(Security::class);
        $security->method('isGrantedForUser')->willReturnCallback(function () use (&$inTransaction, &$steps): bool {
            $this->assertTrue($inTransaction, 'asked under the locks');
            $steps[] = ['the voter', null];

            return true;
        });

        $this->buildService(entityManager: $entityManager, security: $security)->joinTeam($player, $team);

        $this->assertSame(
            [[$team, LockMode::PESSIMISTIC_WRITE], [$player, LockMode::PESSIMISTIC_WRITE], ['the voter', null]],
            $steps,
        );
        $this->assertSame($team, $player->team);
    }

    public function testDeleteTeamDeletesWhenNoMatchesExist(): void
    {
        // 1. Mock dependencies
        $repository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createMock(MatchResultRepository::class);

        // 2. Setup Data
        $owner = new UserEntity();
        $team = new TeamEntity($owner);
        $team->id = 1;
        $member = new UserEntity();

        // Simulate relationship
        $member->team = $team;
        $team->members = new ArrayCollection([$member]);
        $team->owner = $owner;

        // 3. Expectations
        $matchResultRepository->expects($this->once())
            ->method('hasTeamMatches')
            ->with($team->id)
            ->willReturn(false);

        // Expectation: remove and flush must be called
        $entityManager->expects($this->once())
            ->method('remove')
            ->with($team);
        $entityManager->expects($this->once())
            ->method('flush');

        // 4. Execute
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $repository, $security, $this->createStub(EventDispatcherInterface::class), $this->createStub(UserPresenceRepository::class));
        $service->deleteTeam($owner, $team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
        $this->assertFalse($team->isDeactivated, 'Team should not be marked as deactivated for hard deletion');
        $this->assertNull($team->owner, 'Team should be owned by nobody before deletion');
    }

    public function testDeleteTeamThrowsWhenMatchesExist(): void
    {
        // 1. Mock dependencies
        $repository = $this->createStub(TeamRepository::class);
        $security = $this->createStub(Security::class);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $logger = $this->createStub(LoggerInterface::class);
        $matchResultRepository = $this->createMock(MatchResultRepository::class);

        // 2. Setup Data
        $owner = new UserEntity();
        $team = new TeamEntity($owner);
        $team->id = 1;

        // Expectations
        $matchResultRepository->expects($this->once())
            ->method('hasTeamMatches')
            ->with($team->id)
            ->willReturn(true);

        $entityManager->method('remove')
            ->willThrowException(new \Exception('Should not be called'));

        // 3. Execute
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $repository, $security, $this->createStub(EventDispatcherInterface::class), $this->createStub(UserPresenceRepository::class));

        $this->expectException(\LogicException::class);
        $service->deleteTeam($owner, $team);
    }

    public function testRemoveMemberDetachesMemberAndDispatchesEvent(): void
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $team = new TeamEntity($captain);
        $team->members->add($captain);
        $member = new UserEntity();
        $member->id = 2;
        $member->team = $team;
        $team->members->add($member);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(static fn(TeamMemberRemovedEvent $event): bool =>
                $event->team === $team && $event->member === $member && $event->removedBy === $captain
            ))
            ->willReturnArgument(0);

        $service = $this->buildService(entityManager: $entityManager, eventDispatcher: $eventDispatcher);
        $service->removeMember($captain, $team, $member);

        $this->assertNull($member->team, 'Removed member must be teamless');
        $this->assertFalse($team->members->contains($member), 'Removed member must leave the roster');
        $this->assertTrue($team->members->contains($captain), 'The captain stays on the roster');
    }

    public function testRemoveMemberRefusesToRemoveTheCaptain(): void
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $team = new TeamEntity($captain);
        $captain->team = $team;
        $team->members->add($captain);

        $service = $this->buildService();

        $this->expectException(\LogicException::class);
        $service->removeMember($captain, $team, $captain);
    }

    public function testRemoveMemberRefusesUserOfAnotherTeam(): void
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $team = new TeamEntity($captain);
        $team->members->add($captain);

        $outsider = new UserEntity();
        $outsider->id = 2;
        $otherTeam = new TeamEntity(new UserEntity());
        $outsider->team = $otherTeam;
        $otherTeam->members->add($outsider);

        $service = $this->buildService();

        try {
            $service->removeMember($captain, $team, $outsider);
            $this->fail('Removing a user of another team must throw');
        } catch (\LogicException) {
            $this->assertSame($otherTeam, $outsider->team, 'The outsider keeps their own team');
        }
    }

    public function testUpdateTeamDispatchesEventWhenCaptainChanges(): void
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $team = new TeamEntity($captain);
        $team->members->add($captain);
        $member = new UserEntity();
        $member->id = 2;
        $member->team = $team;
        $team->members->add($member);

        // the edit form has mapped the new captain onto the team
        $team->owner = $member;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(static fn(TeamCaptainChangedEvent $event): bool =>
                $event->team === $team
                && $event->newCaptain === $member
                && $event->previousCaptain === $captain
                && $event->changedBy === $captain
            ))
            ->willReturnArgument(0);

        $service = $this->buildService(entityManager: $entityManager, eventDispatcher: $eventDispatcher);
        $service->updateTeam($captain, $team, $captain);
    }

    public function testUpdateTeamDispatchesNoEventWhenCaptainIsUnchanged(): void
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $team = new TeamEntity($captain);
        $team->members->add($captain);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects($this->never())->method('dispatch');

        $service = $this->buildService(eventDispatcher: $eventDispatcher);
        $service->updateTeam($captain, $team, $captain);
    }

    /**
     * A deactivated team never has a captain, so its leave page must not
     * report a missing one as an error.
     */
    public function testViewDataOfADeactivatedTeamLogsNoMissingCaptain(): void
    {
        $team = new TeamEntity();
        $team->id = 7;
        $team->isDeactivated = true;

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');
        $service = new TeamService(
            $this->createStub(EntityManagerInterface::class),
            $logger,
            new EloCalculator(new EloParameters()),
            $this->createStub(MatchResultRepository::class),
            $this->createStub(TeamRepository::class),
            $this->createStub(Security::class),
            $this->createStub(EventDispatcherInterface::class),
            $this->createStub(UserPresenceRepository::class),
        );

        $viewData = $service->getViewData($team, false);

        $this->assertTrue($viewData->isDeactivated);
    }

    /** "Last seen" in the roster is the player list's value (UserPresenceRepository::lastSeen). */
    public function testGetViewDataRosterCarriesCountryAndLastSeen(): void
    {
        $team = $this->buildTeam(1, 'Alpha');
        $member = new UserEntity();
        $member->id = 7;
        $member->username = 'roster-member';
        $member->country = 'DE';
        $team->members->add($member);
        $seen = new \DateTimeImmutable('2026-09-01 12:00:00');
        $presence = $this->createStub(UserPresenceRepository::class);
        $presence->method('lastSeen')->willReturn([7 => $seen]);

        $viewData = $this->buildService(presenceRepository: $presence)->getViewData($team, true);

        $this->assertCount(1, $viewData->members);
        $this->assertSame('DE', $viewData->members[0]->country);
        $this->assertSame($seen, $viewData->members[0]->lastSeenAt);
        $this->assertFalse($viewData->members[0]->isOwner);
    }

    /**
     * The roster shows each member's picture (docs/design/daylight.md
     * "Player pictures").
     */
    public function testGetViewDataRosterCarriesThePicture(): void
    {
        $team = $this->buildTeam(1, 'Alpha');
        $member = new UserEntity();
        $member->id = 7;
        $member->username = 'roster-member';
        $member->avatarFilename = 'roster-member.png';
        $team->members->add($member);

        $viewData = $this->buildService()->getViewData($team, true);

        $this->assertSame('roster-member.png', $viewData->members[0]->avatarFilename);
    }

    public function testGetViewDataMarksMembersRemovableForTheCaptainOnly(): void
    {
        $team = $this->buildTeam(1, 'Alpha');
        $team->owner->id = 1;
        $team->members->add($team->owner);
        $member = new UserEntity();
        $member->id = 2;
        $member->username = 'roster-member';
        $team->members->add($member);

        $captainView = $this->createStub(Security::class);
        $captainView->method('isGranted')->willReturnCallback(
            static fn(string $attribute): bool => $attribute === PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value
        );
        $members = $this->buildService(security: $captainView)->getViewData($team, true)->members;
        $this->assertSame([false, true], array_map(static fn($m): bool => $m->canBeRemoved, $members));

        $members = $this->buildService()->getViewData($team, true)->members;
        $this->assertSame([false, false], array_map(static fn($m): bool => $m->canBeRemoved, $members));
    }

    /** The captain comes first in every list of members, whatever order the team holds them in. */
    public function testGetViewDataRosterListsTheCaptainFirst(): void
    {
        $team = $this->buildTeam(1, 'Alpha');
        $member = new UserEntity();
        $member->id = 2;
        $member->username = 'roster-member';
        $team->members->add($member);
        $team->owner->id = 1;
        $team->members->add($team->owner);

        $members = $this->buildService()->getViewData($team, true)->members;

        $this->assertSame(['owner-Alpha', 'roster-member'], array_map(static fn($m): string => $m->username, $members));
    }

    public function testGetViewDataDerivesScoreFromLatestMatchResult(): void
    {
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findLatestRatingForTeam')->willReturn(1350);

        $service = $this->buildService(matchResultRepository: $matchResultRepository);
        $viewData = $service->getViewData($this->buildTeam(1, 'Alpha'), false);

        $this->assertSame(1350, $viewData->score);
    }

    public function testGetViewDataFallsBackToDefaultRatingWithoutMatches(): void
    {
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findLatestRatingForTeam')->willReturn(null);

        $service = $this->buildService(matchResultRepository: $matchResultRepository);
        $viewData = $service->getViewData($this->buildTeam(1, 'Alpha'), false);

        $this->assertSame(1200, $viewData->score);
    }

    /**
     * Activity earns one point per 15 minutes of match time, and the hours of a
     * match count as well: a one-hour match earns 4 points, not 0.
     */
    #[DataProvider('provideMatchDurations')]
    public function testGetViewDataWeighsActivityByMatchDuration(string $duration, float $expectedActivity): void
    {
        $match = new MatchEntity(new UserEntity());
        $match->duration = new \DateInterval($duration);
        $matchResult = new MatchResultEntity();
        $matchResult->match = $match;

        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('getRecentMatches')->willReturn([$matchResult]);

        $service = $this->buildService(matchResultRepository: $matchResultRepository);
        $viewData = $service->getViewData($this->buildTeam(1, 'Alpha'), false);

        $this->assertEqualsWithDelta($expectedActivity, $viewData->activity, 0.0001);
    }

    public static function provideMatchDurations(): iterable
    {
        yield '30 minutes earn 2 points' => ['PT30M', 2.0];
        yield '60 minutes earn 4 points' => ['PT1H', 4.0];
        yield '90 minutes earn 6 points' => ['PT1H30M', 6.0];
        yield '90 minutes given as minutes only earn 6 points' => ['PT90M', 6.0];
    }

    public function testGetListViewDataSortsByDerivedScore(): void
    {
        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findAllNotDeactivated')->willReturn([
            $this->buildTeam(1, 'Alpha'),
            $this->buildTeam(2, 'Bravo'),
            $this->buildTeam(3, 'Charlie'),
            $this->buildTeam(4, 'Delta'),
        ]);

        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findLatestRatingsPerTeam')->willReturn([
            1 => 1100,
            2 => 1500,
        ]);

        $service = $this->buildService($teamRepository, $matchResultRepository);
        $list = $service->getListViewData();

        // All four were founded just now, so all are active and ranked.
        // Bravo leads, unrated teams share the default 1200 in name order, Alpha last.
        $this->assertSame(
            [['Bravo', 1500], ['Charlie', 1200], ['Delta', 1200], ['Alpha', 1100]],
            array_map(static fn($entry): array => [$entry->team->name, $entry->team->score], $list->active),
        );
        $this->assertSame([], $list->inactive);
        $this->assertSame([1, 2, 2, 4], array_map(static fn($entry): ?int => $entry->rank, $list->active), 'equal ratings share a place');
    }

    /** Both come for all teams at once; a team missing there has no recent match, or no member. */
    public function testGetListViewDataShowsEachTeamsActivityAndMemberCount(): void
    {
        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findAllNotDeactivated')->willReturn([$this->buildTeam(1, 'Alpha'), $this->buildTeam(2, 'Bravo')]);
        $teamRepository->method('countMembersPerTeam')->willReturn([1 => 4]);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findDurationsPerTeamSince')->willReturn([1 => [new \DateInterval('PT30M'), new \DateInterval('PT1H')]]);

        $list = $this->buildService($teamRepository, $matchResultRepository)->getListViewData();

        $this->assertSame(
            [['Alpha', 6.0, 4], ['Bravo', 0.0, 0]],
            array_map(static fn($entry): array => [$entry->team->name, $entry->team->activity, $entry->team->memberCount], $list->active),
        );
    }

    public function testGetListViewDataPutsTeamsWithoutRecentPlayInactiveMostRecentFirst(): void
    {
        $now = new \DateTimeImmutable('2026-12-10 12:00:00');
        $teams = [];
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $i => $name) {
            $teams[] = $team = $this->buildTeam($i + 1, $name);
            $team->created = new \DateTimeImmutable('2001-01-01');
        }
        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findAllNotDeactivated')->willReturn($teams);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findLatestRatingsPerTeam')->willReturn([]);
        $matchResultRepository->method('findLastMatchTimesPerTeam')->willReturn([
            2 => new \DateTimeImmutable('2026-12-01'),
            3 => new \DateTimeImmutable('2025-01-01'),
            4 => new \DateTimeImmutable('2026-06-01'),
        ]);

        $list = $this->buildService($teamRepository, $matchResultRepository)->getListViewData($now);

        $names = static fn(array $entries): array => array_map(static fn($entry): string => $entry->team->name, $entries);
        $this->assertSame(['Bravo'], $names($list->active));
        $this->assertSame(['Delta', 'Charlie', 'Alpha'], $names($list->inactive), 'most recent first, never played last');
    }

    /**
     * Runs the callback like Doctrine does: the work, then one save.
     */
    private function runsTransactions(Stub&EntityManagerInterface $entityManager): void
    {
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $func) use ($entityManager): mixed {
                $result = $func($entityManager);
                $entityManager->flush();

                return $result;
            },
        );
    }

    private function buildTeam(int $id, string $name): TeamEntity
    {
        $owner = new UserEntity();
        $owner->username = 'owner-' . $name;

        $team = new TeamEntity($owner);
        $team->id = $id;
        $team->name = $name;

        return $team;
    }

    private function buildService(
        ?TeamRepository $teamRepository = null,
        ?MatchResultRepository $matchResultRepository = null,
        ?EntityManagerInterface $entityManager = null,
        ?EventDispatcherInterface $eventDispatcher = null,
        ?Security $security = null,
        ?UserPresenceRepository $presenceRepository = null,
    ): TeamService {
        return new TeamService(
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            $this->createStub(LoggerInterface::class),
            new EloCalculator(new EloParameters()),
            $matchResultRepository ?? $this->createStub(MatchResultRepository::class),
            $teamRepository ?? $this->createStub(TeamRepository::class),
            $security ?? $this->createStub(Security::class),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
            $presenceRepository ?? $this->createStub(UserPresenceRepository::class),
        );
    }
}
