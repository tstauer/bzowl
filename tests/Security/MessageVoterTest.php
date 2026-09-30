<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\MessageRecipientRepository;
use App\Security\MessageVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class MessageVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    private function makeRecipientRepository(bool $isRecipient = false): MessageRecipientRepository
    {
        $repository = $this->createStub(MessageRecipientRepository::class);
        $repository->method('findOneBy')->willReturn(
            $isRecipient ? new MessageRecipientEntity() : null
        );

        return $repository;
    }

    /**
     * Emulates the DB lookup for a single stored copy: criteria that exclude
     * soft-deleted rows do not match a copy the user already deleted.
     */
    private function makeRecipientRepositoryWithCopy(MessageRecipientEntity $copy): MessageRecipientRepository
    {
        $repository = $this->createStub(MessageRecipientRepository::class);
        $repository->method('findOneBy')->willReturnCallback(
            static fn(array $criteria): ?MessageRecipientEntity => array_key_exists('isDeleted', $criteria)
                && $criteria['isDeleted'] !== $copy->isDeleted ? null : $copy
        );

        return $repository;
    }

    public function testVoteAbstainsWhenSubjectIsNotMessage(): void
    {
        $voter = new MessageVoter($this->makeRecipientRepository());
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::MESSAGE_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public static function provideAnonymousDecisions(): array
    {
        return [
            'anonymous denied for view' => [PermissionEnum::MESSAGE_VIEW->value],
            'anonymous denied for create' => [PermissionEnum::MESSAGE_CREATE->value],
            'anonymous denied for delete' => [PermissionEnum::MESSAGE_DELETE->value],
        ];
    }

    #[DataProvider('provideAnonymousDecisions')]
    public function testAnonymousDenied(string $attribute): void
    {
        $voter = new MessageVoter($this->makeRecipientRepository());
        $token = $this->makeToken(null);

        $result = $voter->vote($token, new MessageEntity(), [$attribute]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public static function provideViewDecisions(): array
    {
        return [
            'user without permission denied' => [
                new UserEntity(),
                true,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission but not recipient denied' => [
                (new UserEntity())->setPermissions([PermissionEnum::MESSAGE_VIEW->value]),
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission and recipient granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MESSAGE_VIEW->value]),
                true,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin without permission denied' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin with permission but not recipient denied' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value])
                    ->setPermissions([PermissionEnum::MESSAGE_VIEW->value]),
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin with permission and recipient granted' => [
                (new UserEntity())->setRoles([PermissionEnum::ROLE_ADMIN->value])
                    ->setPermissions([PermissionEnum::MESSAGE_VIEW->value]),
                true,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideViewDecisions')]
    public function testViewDecisions(UserEntity $user, bool $isRecipient, int $expected): void
    {
        $voter = new MessageVoter($this->makeRecipientRepository($isRecipient));
        $token = $this->makeToken($user);

        $result = $voter->vote($token, new MessageEntity(), [PermissionEnum::MESSAGE_VIEW->value]);

        $this->assertSame($expected, $result);
    }

    public static function provideDeleteDecisions(): array
    {
        return [
            'user without permission denied' => [
                new UserEntity(),
                true,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission but not recipient denied' => [
                (new UserEntity())->setPermissions([PermissionEnum::MESSAGE_DELETE->value]),
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission and recipient granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MESSAGE_DELETE->value]),
                true,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideDeleteDecisions')]
    public function testDeleteDecisions(UserEntity $user, bool $isRecipient, int $expected): void
    {
        $voter = new MessageVoter($this->makeRecipientRepository($isRecipient));
        $token = $this->makeToken($user);

        $result = $voter->vote($token, new MessageEntity(), [PermissionEnum::MESSAGE_DELETE->value]);

        $this->assertSame($expected, $result);
    }

    public static function provideRecipientBoundAttributes(): array
    {
        return [
            'view' => [PermissionEnum::MESSAGE_VIEW->value],
            'delete' => [PermissionEnum::MESSAGE_DELETE->value],
        ];
    }

    #[DataProvider('provideRecipientBoundAttributes')]
    public function testSoftDeletedCopyNoLongerGrantsAccess(string $attribute): void
    {
        $copy = new MessageRecipientEntity();
        $copy->isDeleted = true;
        $voter = new MessageVoter($this->makeRecipientRepositoryWithCopy($copy));
        $token = $this->makeToken((new UserEntity())->setPermissions([$attribute]));

        $result = $voter->vote($token, new MessageEntity(), [$attribute]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    #[DataProvider('provideRecipientBoundAttributes')]
    public function testActiveCopyGrantsAccess(string $attribute): void
    {
        $voter = new MessageVoter($this->makeRecipientRepositoryWithCopy(new MessageRecipientEntity()));
        $token = $this->makeToken((new UserEntity())->setPermissions([$attribute]));

        $result = $voter->vote($token, new MessageEntity(), [$attribute]);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
    }

    public static function provideCreateDecisions(): array
    {
        return [
            'user without permission denied' => [
                new UserEntity(),
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission granted' => [
                (new UserEntity())->setPermissions([PermissionEnum::MESSAGE_CREATE->value]),
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideCreateDecisions')]
    public function testCreateDecisions(UserEntity $user, int $expected): void
    {
        $voter = new MessageVoter($this->makeRecipientRepository());
        $token = $this->makeToken($user);

        $result = $voter->vote($token, new MessageEntity(), [PermissionEnum::MESSAGE_CREATE->value]);

        $this->assertSame($expected, $result);
    }

    public function testDenyExplainsTheReason(): void
    {
        $voter = new MessageVoter($this->makeRecipientRepository(false));
        $token = $this->makeToken((new UserEntity())->setPermissions([PermissionEnum::MESSAGE_VIEW->value]));
        $vote = new Vote();

        $result = $voter->vote($token, new MessageEntity(), [PermissionEnum::MESSAGE_VIEW->value], $vote);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame(['The user is not a recipient of this message, or the copy was deleted.'], $vote->reasons);
    }
}
