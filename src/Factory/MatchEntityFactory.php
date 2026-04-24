<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\MatchEntity;
use DateInterval;
use DateTimeImmutable;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<MatchEntity>
 */
final class MatchEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return MatchEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'duration' => new DateInterval('PT'.self::faker()->numberBetween(10, 60).'M'),
            'timestamp' => DateTimeImmutable::createFromMutable(self::faker()->dateTimeThisYear()),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this// ->afterInstantiate(function(MatchEntity $matchEntity): void {})
            ;
    }
}
