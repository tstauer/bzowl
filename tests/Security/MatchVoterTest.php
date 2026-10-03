<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\MatchEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Security\MatchVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class MatchVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    public function testVoteAbstainsWhenSubjectIsNotMatch(): void
    {
        $voter = new MatchVoter([]);
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::MATCH_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public static function provideViewDecisions(): array
    {
        return [
            'anonymous allowed by config' => [
                null,
                [PermissionEnum::MATCH_VIEW->value],
                VoterInterface::ACCESS_GRANTED,
            ],
            'anonymous denied by config' => [
                null,
                [],
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MATCH_VIEW->value]),
                [],
                VoterInterface::ACCESS_GRANTED,
            ],
            'user without permission denied' => [
                new UserEntity(),
                [],
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    #[DataProvider('provideViewDecisions')]
    public function testViewDecisions(?UserEntity $user, array $anonPermissions, int $expected): void
    {
        $voter = new MatchVoter($anonPermissions);
        $token = $this->makeToken($user);

        $result = $voter->vote($token, new MatchEntity(new UserEntity()), [PermissionEnum::MATCH_VIEW->value]);

        $this->assertSame($expected, $result);
    }

    public static function provideModifyDecisions(): array
    {
        return [
            'anonymous denied for create' => [
                null,
                PermissionEnum::MATCH_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'anonymous denied for edit' => [
                null,
                PermissionEnum::MATCH_EDIT->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'anonymous denied for delete' => [
                null,
                PermissionEnum::MATCH_DELETE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with create permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MATCH_CREATE->value]),
                PermissionEnum::MATCH_CREATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'user without create permission denied' => [
                new UserEntity(),
                PermissionEnum::MATCH_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with edit permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MATCH_EDIT->value]),
                PermissionEnum::MATCH_EDIT->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'user with delete permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MATCH_DELETE->value]),
                PermissionEnum::MATCH_DELETE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin can create' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                PermissionEnum::MATCH_CREATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin can edit' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                PermissionEnum::MATCH_EDIT->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin can delete' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                PermissionEnum::MATCH_DELETE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideModifyDecisions')]
    public function testModifyDecisions(?UserEntity $user, string $attribute, int $expected): void
    {
        $voter = new MatchVoter([]);
        $token = $this->makeToken($user);

        $result = $voter->vote($token, new MatchEntity(new UserEntity()), [$attribute]);

        $this->assertSame($expected, $result);
    }

    public function testDenyExplainsTheReason(): void
    {
        $voter = new MatchVoter([]);
        $token = $this->makeToken(null);
        $vote = new Vote();

        $result = $voter->vote($token, new MatchEntity(new UserEntity()), [PermissionEnum::MATCH_EDIT->value], $vote);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame(['The user is not logged in.'], $vote->reasons);
    }
}
