<?php

namespace App\Tests\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Security\TeamVoter;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public static function provideViewDecisions(): array
    {
        return [
            'anonymous allowed by config' => [
                null,
                [PermissionEnum::TEAM_VIEW->value],
                VoterInterface::ACCESS_GRANTED,
            ],
            'anonymous denied by config' => [
                null,
                [],
                VoterInterface::ACCESS_DENIED,
            ],
            'user allowed by permission' => [
                new UserEntity()->setPermissions([PermissionEnum::TEAM_VIEW->value]),
                [PermissionEnum::TEAM_VIEW->value],
                VoterInterface::ACCESS_GRANTED,
            ],
            'user denied without permission' => [
                new UserEntity(),
                [PermissionEnum::TEAM_VIEW->value],
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public static function provideCreateDecisions(): array
    {
        $userWithTeam = new UserEntity();
        $userWithTeam->team = new TeamEntity();

        return [
            'anonymous denied' => [
                null,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with team denied' => [
                $userWithTeam,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission granted' => [
                new UserEntity()->setPermissions([PermissionEnum::TEAM_CREATE->value]),
                VoterInterface::ACCESS_GRANTED,
            ],
            'user without permission denied' => [
                new UserEntity(),
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public static function provideManageDecisions(): array
    {
        $owner = new UserEntity();
        $owner->id = 10;
        $ownedTeam = new TeamEntity();
        $ownedTeam->owner = $owner;

        $otherOwner = new UserEntity();
        $otherOwner->id = 20;
        $otherTeam = new TeamEntity();
        $otherTeam->owner = $otherOwner;

        $userWithPermission = new UserEntity()->setPermissions([PermissionEnum::TEAM_EDIT->value]);

        return [
            'admin can delete' => [
                new UserEntity()->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                new TeamEntity(),
                PermissionEnum::TEAM_DELETE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'owner can deactivate' => [
                $owner,
                $ownedTeam,
                PermissionEnum::TEAM_DEACTIVATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'non-owner without permission denied' => [
                new UserEntity(),
                $otherTeam,
                PermissionEnum::TEAM_EDIT->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner with permission granted' => [
                $userWithPermission,
                $otherTeam,
                PermissionEnum::TEAM_EDIT->value,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    public static function provideUnhandledAttributeDecisions(): array
    {
        return [
            'permission granted' => [
                new UserEntity()->setPermissions([PermissionEnum::TEAM_REACTIVATE->value]),
                VoterInterface::ACCESS_GRANTED,
            ],
            'permission denied' => [
                new UserEntity(),
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public function testVoteAbstainsWhenSubjectIsNotTeam(): void
    {
        $voter = new TeamVoter([PermissionEnum::TEAM_VIEW->value]);
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    #[DataProvider('provideViewDecisions')]
    public function testViewDecisions(?UserEntity $user, array $anonPermissions, int $expected): void
    {
        $voter = new TeamVoter($anonPermissions);
        $token = $this->makeToken($user);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideCreateDecisions')]
    public function testCreateDecisions(?UserEntity $user, int $expected): void
    {
        $voter = new TeamVoter([]);
        $token = $this->makeToken($user);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_CREATE->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideManageDecisions')]
    public function testManageDecisions(UserEntity $user, TeamEntity $team, string $attribute, int $expected): void
    {
        $voter = new TeamVoter([]);
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [$attribute]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideUnhandledAttributeDecisions')]
    public function testUnhandledAttributeDecisions(UserEntity $user, int $expected): void
    {
        $voter = new TeamVoter([]);
        $token = $this->makeToken($user);
        $team = new TeamEntity();

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_REACTIVATE->value]);

        $this->assertSame($expected, $result);
    }
}
