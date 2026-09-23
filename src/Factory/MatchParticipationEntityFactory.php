<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\MatchParticipationEntity;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<MatchParticipationEntity>
 */
final class MatchParticipationEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return MatchParticipationEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'matchResult' => MatchResultEntityFactory::new(),
            'user' => UserEntityFactory::new(),
            'newRating' => self::faker()->numberBetween(1000, 1500),
            'oldRating' => self::faker()->numberBetween(1000, 1500),
        ];
    }
}
