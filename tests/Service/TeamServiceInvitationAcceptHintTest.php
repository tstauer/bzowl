<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\InvitationAcceptHintViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationAcceptHintEnum;
use App\Enum\PermissionEnum;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Repository\UserPresenceRepository;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\TeamService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A player on a team accepts an invitation only after leaving it. The hint
 * says which way out fits, and whether the player may take it, so the page
 * never links to "no access" (the user, 2026-10-31 and 2026-11-06).
 */
final class TeamServiceInvitationAcceptHintTest extends TestCase
{
    public function testAMemberIsToldToLeave(): void
    {
        [$team, , $member] = $this->teamOf(2);

        $hint = $this->service([PermissionEnum::TEAM_LEAVE->value])->getInvitationAcceptHint($member);

        self::assertEquals(new InvitationAcceptHintViewData($team->id, $team->name, InvitationAcceptHintEnum::LEAVE, true), $hint);
    }

    public function testACaptainWithMembersIsToldToHandOver(): void
    {
        [$team, $captain] = $this->teamOf(2);

        $hint = $this->service([PermissionEnum::TEAM_CAPTAIN_EDIT->value])->getInvitationAcceptHint($captain);

        self::assertEquals(new InvitationAcceptHintViewData($team->id, $team->name, InvitationAcceptHintEnum::HAND_OVER, true), $hint);
    }

    public function testACaptainWhoMayNotEditGetsNoLink(): void
    {
        [, $captain] = $this->teamOf(2);

        $hint = $this->service([])->getInvitationAcceptHint($captain);

        self::assertSame([InvitationAcceptHintEnum::HAND_OVER, false], [$hint?->way, $hint?->linkAllowed]);
    }

    public function testTheOnlyMemberIsToldToDeleteTheTeam(): void
    {
        [, $captain] = $this->teamOf(1);

        $hint = $this->service([PermissionEnum::TEAM_CAPTAIN_DELETE->value])->getInvitationAcceptHint($captain);

        self::assertSame([InvitationAcceptHintEnum::DELETE, true], [$hint?->way, $hint?->linkAllowed]);
    }

    public function testTheOnlyMemberOfATeamWithMatchesIsToldToDeactivateIt(): void
    {
        [, $captain] = $this->teamOf(1);

        $hint = $this->service([PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value], hasMatches: true)->getInvitationAcceptHint($captain);

        self::assertSame([InvitationAcceptHintEnum::DEACTIVATE, true], [$hint?->way, $hint?->linkAllowed]);
    }

    public function testTheOnlyMemberWhoMayNotDeleteGetsNoLink(): void
    {
        [, $captain] = $this->teamOf(1);

        foreach ([false => InvitationAcceptHintEnum::DELETE, true => InvitationAcceptHintEnum::DEACTIVATE] as $hasMatches => $way) {
            $hint = $this->service([], hasMatches: (bool) $hasMatches)->getInvitationAcceptHint($captain);

            self::assertSame([$way, false], [$hint?->way, $hint?->linkAllowed]);
        }
    }

    public function testAPlayerLeftOnADeactivatedTeamIsToldToLeaveIt(): void
    {
        // The voter lets anyone leave a deactivated team, the captain too.
        [$team, $captain] = $this->teamOf(1);
        $team->isDeactivated = true;

        $hint = $this->service([PermissionEnum::TEAM_LEAVE->value])->getInvitationAcceptHint($captain);

        self::assertSame([InvitationAcceptHintEnum::LEAVE, true], [$hint?->way, $hint?->linkAllowed]);
    }

    public function testNoHintWithoutATeam(): void
    {
        self::assertNull($this->service([PermissionEnum::TEAM_LEAVE->value])->getInvitationAcceptHint(new UserEntity()));
    }

    /**
     * @param list<string> $granted what Security::isGranted says yes to, on the player's team
     */
    private function service(array $granted, bool $hasMatches = false): TeamService
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(
            static fn(string $attribute): bool => in_array($attribute, $granted, true),
        );
        $matchResults = $this->createStub(MatchResultRepository::class);
        $matchResults->method('hasTeamMatches')->willReturn($hasMatches);

        return new TeamService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(LoggerInterface::class),
            new EloCalculator(new EloParameters()),
            $matchResults,
            $this->createStub(TeamRepository::class),
            $security,
            $this->createStub(EventDispatcherInterface::class),
            $this->createStub(UserPresenceRepository::class),
        );
    }

    /**
     * @return array{TeamEntity, UserEntity, ?UserEntity} the team, its captain, and a member when there are two
     */
    private function teamOf(int $members): array
    {
        $captain = new UserEntity();
        $team = new TeamEntity($captain);
        $team->id = 7;
        $team->name = 'Treutel-Olson';
        $team->members->add($captain);
        $captain->team = $team;
        $member = null;
        if ($members === 2) {
            $member = new UserEntity();
            $team->members->add($member);
            $member->team = $team;
        }

        return [$team, $captain, $member];
    }
}
