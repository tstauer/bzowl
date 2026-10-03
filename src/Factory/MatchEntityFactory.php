<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\MatchEntity;
use DateInterval;
use DateTimeImmutable;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\lazy;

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
            // Borrow an existing user, so many matches do not fill the player list.
            'createdBy' => lazy(static fn() => UserEntityFactory::randomOrCreate()),
            'duration' => new DateInterval('PT'.self::faker()->numberBetween(10, 60).'M'),
            'timestamp' => DateTimeImmutable::createFromMutable(self::faker()->dateTimeThisYear()),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this
            // Entered shortly after the match ended, unless the story says otherwise.
            // Without this, every fixture match would read as entered when the
            // fixtures were loaded.
            ->beforeInstantiate(static function (array $parameters): array {
                if (!array_key_exists('createdAt', $parameters)) {
                    $parameters['createdAt'] = $parameters['timestamp']
                        ->add($parameters['duration'])
                        ->modify('+10 minutes');
                }

                return $parameters;
            });
    }
}
