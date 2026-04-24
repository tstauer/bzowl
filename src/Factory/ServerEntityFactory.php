<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ServerEntity;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<ServerEntity>
 */
final class ServerEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return ServerEntity::class;
    }

    /**
     * @see https://symfony.com/bundles/ZenstruckFoundryBundle/current/index.html#model-factories
     *
     * @todo add your default values here
     */
    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'currentPlayers' => self::faker()->randomNumber(),
            'host' => self::faker()->text(255),
            'name' => self::faker()->text(100),
            'owner' => self::faker()->text(180),
            'port' => self::faker()->randomNumber(),
        ];
    }

    /**
     * @see https://symfony.com/bundles/ZenstruckFoundryBundle/current/index.html#initialization
     */
    #[\Override]
    protected function initialize(): static
    {
        return $this// ->afterInstantiate(function(ServerEntity $serverEntity): void {})
            ;
    }
}
