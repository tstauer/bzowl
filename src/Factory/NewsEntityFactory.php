<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\NewsEntity;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<NewsEntity>
 */
final class NewsEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return NewsEntity::class;
    }

    /**
     * @see https://symfony.com/bundles/ZenstruckFoundryBundle/current/index.html#model-factories
     */
    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'title' => self::faker()->sentence(4),
            'rawContent' => self::faker()->paragraph(),
            'page' => 'news',
        ];
    }

    /**
     * @see https://symfony.com/bundles/ZenstruckFoundryBundle/current/index.html#initialization
     */
    #[\Override]
    protected function initialize(): static
    {
        return $this;
    }
}
