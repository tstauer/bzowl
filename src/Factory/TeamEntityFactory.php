<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\TeamEntity;
use DateTimeImmutable;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<TeamEntity>
 */
final class TeamEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return TeamEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'name' => substr(self::faker()->unique()->company(), 0, 30),
            'description' => substr(self::faker()->paragraph(), 0, 250),
            'rawDescription' => self::faker()->paragraph(),
            'score' => 1200,
            'isPubliclyJoinable' => true,
            'created' => DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'isDeactivated' => false,
            'owner' => UserEntityFactory::new(),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this
            ->afterInstantiate(function (TeamEntity $team): void {
                if ($team->owner) {
                    $team->owner->team = $team;
                    if (!$team->members->contains($team->owner)) {
                        $team->members->add($team->owner);
                    }
                }

                // Add 1 to 19 additional members (total roster size: 2 to 20 users)
                $extraCount = self::faker()->numberBetween(1, 19);
                $extraUsers = UserEntityFactory::createMany($extraCount, [
                    'team' => $team,
                ]);

                foreach ($extraUsers as $user) {
                    $team->members->add($user);
                }
            });
    }
}
