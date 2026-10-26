<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Security\UserVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class UserVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    public function testVoteAbstainsWhenSubjectIsNotUser(): void
    {
        $voter = new UserVoter([]);
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::USER_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public static function provideViewDecisions(): array
    {
        return [
            'anonymous allowed by config' => [
                null,
                [PermissionEnum::USER_VIEW->value],
                VoterInterface::ACCESS_GRANTED,
            ],
            'anonymous denied by config' => [
                null,
                [],
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::USER_VIEW->value]),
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
    public function testViewDecisions(?UserEntity $currentUser, array $anonPermissions, int $expected): void
    {
        $voter = new UserVoter($anonPermissions);
        $token = $this->makeToken($currentUser);
        $targetUser = new UserEntity();

        $result = $voter->vote($token, $targetUser, [PermissionEnum::USER_VIEW->value]);

        $this->assertSame($expected, $result);
    }

    public static function provideEditDecisions(): array
    {
        $self = new UserEntity();
        $self->id = 10;

        $other = new UserEntity();
        $other->id = 20;

        $admin = new UserEntity();
        $admin->id = 30;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        return [
            'anonymous denied' => [
                null,
                $other,
                VoterInterface::ACCESS_DENIED,
            ],
            'user can edit self with permission' => [
                (clone $self)->setPermissions([PermissionEnum::USER_EDIT->value]),
                $self,
                VoterInterface::ACCESS_GRANTED,
            ],
            'user cannot edit self without permission' => [
                $self,
                $self,
                VoterInterface::ACCESS_DENIED,
            ],
            'user cannot edit other even with permission' => [
                (clone $self)->setPermissions([PermissionEnum::USER_EDIT->value]),
                $other,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin can edit other' => [
                $admin,
                $other,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin can edit self' => [
                $admin,
                $admin,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideEditDecisions')]
    public function testEditDecisions(?UserEntity $currentUser, UserEntity $targetUser, int $expected): void
    {
        $voter = new UserVoter([]);
        $token = $this->makeToken($currentUser);

        $result = $voter->vote($token, $targetUser, [PermissionEnum::USER_EDIT->value]);

        $this->assertSame($expected, $result);
    }

    public static function provideDeleteDecisions(): array
    {
        $self = new UserEntity();
        $self->id = 10;

        $other = new UserEntity();
        $other->id = 20;

        $admin = new UserEntity();
        $admin->id = 30;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        return [
            'anonymous denied' => [
                null,
                $other,
                VoterInterface::ACCESS_DENIED,
            ],
            'user can delete self with permission' => [
                (clone $self)->setPermissions([PermissionEnum::USER_DELETE->value]),
                $self,
                VoterInterface::ACCESS_GRANTED,
            ],
            'user cannot delete other even with permission' => [
                (clone $self)->setPermissions([PermissionEnum::USER_DELETE->value]),
                $other,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin can delete other' => [
                $admin,
                $other,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideDeleteDecisions')]
    public function testDeleteDecisions(?UserEntity $currentUser, UserEntity $targetUser, int $expected): void
    {
        $voter = new UserVoter([]);
        $token = $this->makeToken($currentUser);

        $result = $voter->vote($token, $targetUser, [PermissionEnum::USER_DELETE->value]);

        $this->assertSame($expected, $result);
    }

    /**
     * Only admins change a username, so they can fix an inappropriate name.
     * Players keep editing the rest of their own profile.
     */
    public static function provideRenameDecisions(): array
    {
        $self = new UserEntity();
        $self->id = 10;

        $other = new UserEntity();
        $other->id = 20;

        $admin = new UserEntity();
        $admin->id = 30;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        return [
            'player cannot rename self, even with the edit permission' => [
                (clone $self)->setPermissions([PermissionEnum::USER_EDIT->value]),
                $self,
                VoterInterface::ACCESS_DENIED,
            ],
            'anonymous denied' => [
                null,
                $other,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin can rename other' => [
                $admin,
                $other,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin can rename self' => [
                $admin,
                $admin,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideRenameDecisions')]
    public function testRenameDecisions(?UserEntity $currentUser, UserEntity $targetUser, int $expected): void
    {
        $voter = new UserVoter([]);
        $token = $this->makeToken($currentUser);

        $result = $voter->vote($token, $targetUser, [PermissionEnum::USER_RENAME->value]);

        $this->assertSame($expected, $result);
    }

    public function testDenyExplainsTheReason(): void
    {
        $currentUser = new UserEntity();
        $currentUser->id = 10;
        $targetUser = new UserEntity();
        $targetUser->id = 20;

        $voter = new UserVoter([]);
        $token = $this->makeToken($currentUser);
        $vote = new Vote();

        $result = $voter->vote($token, $targetUser, [PermissionEnum::USER_EDIT->value], $vote);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame(['Users can only edit or delete their own account.'], $vote->reasons);
    }
}
