<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Security\PermissionVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class PermissionVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    public function testVoteAbstainsWhenSubjectIsNotNull(): void
    {
        $voter = new PermissionVoter([]);
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new TeamEntity(new UserEntity()), [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public function testVoteAbstainsForInvalidAttribute(): void
    {
        $voter = new PermissionVoter([]);
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, null, ['not_a_real_permission']);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public static function provideDecisions(): array
    {
        return [
            'anonymous allowed by config' => [
                null,
                [PermissionEnum::TEAM_VIEW->value],
                PermissionEnum::TEAM_VIEW->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'anonymous denied by config' => [
                null,
                [],
                PermissionEnum::TEAM_VIEW->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::TEAM_CREATE->value]),
                [],
                PermissionEnum::TEAM_CREATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'user without permission denied' => [
                new UserEntity(),
                [],
                PermissionEnum::TEAM_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin always granted' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                [],
                PermissionEnum::TEAM_CREATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin granted for any permission' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                [],
                PermissionEnum::TEAM_REACTIVATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideDecisions')]
    public function testDecisions(?UserEntity $user, array $anonPermissions, string $attribute, int $expected): void
    {
        $voter = new PermissionVoter($anonPermissions);
        $token = $this->makeToken($user);

        $result = $voter->vote($token, null, [$attribute]);

        $this->assertSame($expected, $result);
    }

    public function testDenyExplainsTheReason(): void
    {
        $voter = new PermissionVoter([]);
        $token = $this->makeToken(new UserEntity());
        $vote = new Vote();

        $result = $voter->vote($token, null, [PermissionEnum::TEAM_CREATE->value], $vote);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame([
            sprintf('The user does not have the "%s" permission.', PermissionEnum::TEAM_CREATE->value),
        ], $vote->reasons);
    }
}
