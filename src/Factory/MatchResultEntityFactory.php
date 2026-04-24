<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\MatchResultEntity;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<MatchResultEntity>
 */
final class MatchResultEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return MatchResultEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'match' => MatchEntityFactory::new(),
            'newRating' => self::faker()->numberBetween(1000, 1500),
            'oldRating' => self::faker()->numberBetween(1000, 1500),
            'score' => self::faker()->numberBetween(-10, 10),
            'team' => TeamEntityFactory::new(),
            'teamColor' => self::faker()->randomElement(['red', 'green', 'blue', 'purple']),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this// ->afterInstantiate(function(MatchResultEntity $matchResultEntity): void {})
            ;
    }
}
