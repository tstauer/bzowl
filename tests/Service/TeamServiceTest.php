<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Event\TeamCaptainChangedEvent;
use App\Event\TeamMemberRemovedEvent;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\TeamService;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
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
        $entityManager->expects($this->never())
            ->method('remove');
        $entityManager->expects($this->once())
            ->method('flush');

        // 4. Execute
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $repository, $security, $this->createStub(EventDispatcherInterface::class));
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
        $entityManager->expects($this->once())
            ->method('flush');

        // 3. Service
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $teamRepository, $security, $this->createStub(EventDispatcherInterface::class));

        // 4. Act
        $service->deactivateTeam($owner, $team);

        // 5. Assert: The member should no longer be in the team
        $this->assertNull($member->team, 'Member should be dissociated from the team');
        $this->assertNull($owner->team, 'Owner should be dissociated from the team');
        $this->assertTrue($team->isDeactivated, 'Team should be marked as deactivated');
        $this->assertNull($team->owner, 'Team should be owned by nobody after deactivation');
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
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $repository, $security, $this->createStub(EventDispatcherInterface::class));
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
        $service = new TeamService($entityManager, $logger, new EloCalculator(new EloParameters()), $matchResultRepository, $repository, $security, $this->createStub(EventDispatcherInterface::class));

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

    public function testGetViewDataRosterCarriesLocationAndLastLogin(): void
    {
        $team = $this->buildTeam(1, 'Alpha');
        $member = new UserEntity();
        $member->id = 7;
        $member->username = 'roster-member';
        $member->location = 'Germany';
        $member->lastLoginAt = new \DateTimeImmutable('2026-09-01 12:00:00');
        $team->members->add($member);

        $viewData = $this->buildService()->getViewData($team, true);

        $this->assertCount(1, $viewData->members);
        $this->assertSame('Germany', $viewData->members[0]->location);
        $this->assertSame($member->lastLoginAt, $viewData->members[0]->lastLoginAt);
        $this->assertFalse($viewData->members[0]->isOwner);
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

    public function testGetListViewDataSortsByDerivedScore(): void
    {
        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findAllActive')->willReturn([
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

        // Bravo leads, unrated teams share the default 1200 in name order, Alpha last.
        $this->assertSame(
            [['Bravo', 1500], ['Charlie', 1200], ['Delta', 1200], ['Alpha', 1100]],
            array_map(static fn($team): array => [$team->name, $team->score], $list),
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
    ): TeamService {
        return new TeamService(
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            $this->createStub(LoggerInterface::class),
            new EloCalculator(new EloParameters()),
            $matchResultRepository ?? $this->createStub(MatchResultRepository::class),
            $teamRepository ?? $this->createStub(TeamRepository::class),
            $security ?? $this->createStub(Security::class),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
        );
    }
}
