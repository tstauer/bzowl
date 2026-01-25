<?php

namespace App\Tests\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Security\TeamVoter;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class TeamVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    public function testVoteAbstainsWhenSubjectIsNotTeam(): void
    {
        $voter = new TeamVoter([PermissionEnum::TEAM_VIEW->value]);
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public function testAnonymousUserCanViewWhenPermissionIsInAnonList(): void
    {
        $voter = new TeamVoter([PermissionEnum::TEAM_VIEW->value]);
        $token = $this->makeToken(null);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public function testLoggedInUserStillNeedsViewPermission(): void
    {
        $voter = new TeamVoter([PermissionEnum::TEAM_VIEW->value]);
        $user = new UserEntity();
        $token = $this->makeToken($user);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testAnonymousUserCannotCreateTeam(): void
    {
        $voter = new TeamVoter([]);
        $token = $this->makeToken(null);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_CREATE->value]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testAdminUserCanManageTeams(): void
    {
        $voter = new TeamVoter([]);
        $user = new UserEntity()->setRoles([PermissionEnum::ROLE_ADMIN->value]);
        $token = $this->makeToken($user);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_DELETE->value]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public function testTeamOwnerCanManageWithoutPermission(): void
    {
        $voter = new TeamVoter([]);
        $user = new UserEntity();
        $user->id = 10;

        $team = new TeamEntity();
        $team->owner = $user;

        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_DEACTIVATE->value]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public function testNonOwnerNeedsPermissionToManage(): void
    {
        $voter = new TeamVoter([]);
        $user = new UserEntity();
        $user->id = 1;

        $owner = new UserEntity();
        $owner->id = 2;

        $team = new TeamEntity();
        $team->owner = $owner;

        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_EDIT->value]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testUserWithTeamCannotCreateEvenWithPermission(): void
    {
        $voter = new TeamVoter([]);
        $user = new UserEntity()->setPermissions([PermissionEnum::TEAM_CREATE->value]);
        $user->team = new TeamEntity();
        $token = $this->makeToken($user);

        $team = new TeamEntity();
        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_CREATE->value]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testUserWithoutTeamCanCreateWithPermission(): void
    {
        $voter = new TeamVoter([]);
        $user = new UserEntity()->setPermissions([PermissionEnum::TEAM_CREATE->value]);
        $token = $this->makeToken($user);

        $team = new TeamEntity();
        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_CREATE->value]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public function testDefaultPermissionIsUsedForUnhandledAttributes(): void
    {
        $voter = new TeamVoter([]);
        $user = new UserEntity()->setPermissions([PermissionEnum::TEAM_REACTIVATE->value]);
        $token = $this->makeToken($user);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_REACTIVATE->value]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }
}
