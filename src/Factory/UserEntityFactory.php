<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use DateTimeImmutable;
use Symfony\Component\Intl\Countries;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<UserEntity>
 */
final class UserEntityFactory extends PersistentObjectFactory
{
    private UserPasswordHasherInterface $passwordHasher;

    public function __construct(UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
        $this->passwordHasher = $passwordHasher;
    }

    #[\Override]
    public static function class(): string
    {
        return UserEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'username' => self::faker()->unique()->userName(),
            'password' => 'password',
            'createdAt' => DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'description' => self::faker()->sentence(),
            'adminComments' => '',
            'permissions' => [],
            'roles' => [],
            'status' => UserStatusEnum::ACTIVE,
            'country' => self::faker()->randomElement(Countries::getCountryCodes()),
            'timezone' => self::faker()->timezone(),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this
            ->afterInstantiate(function (UserEntity $user): void {
                if ($user->getPassword()) {
                    $user->setPassword($this->passwordHasher->hashPassword($user, $user->getPassword()));
                }
            });
    }
}
