<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\MessageRecipientEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<MessageRecipientEntity>
 */
final class MessageRecipientEntityFactory extends PersistentObjectFactory
{
    public function __construct()
    {
        parent::__construct();
    }

    #[\Override]
    public static function class(): string
    {
        return MessageRecipientEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'folder' => self::faker()->randomElement(MessageFolderEnum::cases()),
            'isDeleted' => false,
            'message' => MessageEntityFactory::new(),
            'status' => self::faker()->randomElement(MessageStatusEnum::cases()),
            'user' => UserEntityFactory::new(),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this
            // ->afterInstantiate(function(MessageRecipientEntity $messageRecipient): void {})
        ;
    }
}
