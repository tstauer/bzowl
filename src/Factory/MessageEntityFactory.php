<?php

namespace App\Factory;

use App\Entity\MessageEntity;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<MessageEntity>
 */
final class MessageEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return MessageEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'sender' => UserEntityFactory::new(),
            'content' => self::faker()->paragraphs(3, true),
            'sentAt' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeThisYear()),
            'subject' => self::faker()->sentence(4),
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this
            ->afterInstantiate(function (MessageEntity $message): void {
                if (!$message->sender) {
                    return;
                }

                // Mimic MessageService behaviour to automatically create correct recipients based on addressedUsers and addressedTeams
                if ($message->recipients->isEmpty() && ($message->addressedUsers->count(
                        ) > 0 || $message->addressedTeams->count() > 0)) {

                    // Outbox for sender
                    $authorRecipient = new \App\Entity\MessageRecipientEntity();
                    $authorRecipient->user = $message->sender;
                    $authorRecipient->folder = \App\Enum\MessageFolderEnum::OUTBOX;
                    $authorRecipient->status = \App\Enum\MessageStatusEnum::READ;
                    $authorRecipient->message = $message;
                    $message->addRecipient($authorRecipient);

                    $targetUsers = [];
                    foreach ($message->addressedUsers as $addressedUser) {
                        $targetUsers[$addressedUser->id] = $addressedUser;
                    }
                    foreach ($message->addressedTeams as $addressedTeam) {
                        foreach ($addressedTeam->members as $teamUser) {
                            $targetUsers[$teamUser->id] = $teamUser;
                        }
                    }

                    foreach ($targetUsers as $targetUser) {
                        if ($targetUser === $message->sender) {
                            continue;
                        }
                        $recipient = new \App\Entity\MessageRecipientEntity();
                        $recipient->user = $targetUser;
                        $recipient->folder = \App\Enum\MessageFolderEnum::INBOX;
                        // Randomly make some messages unread, some read
                        $recipient->status = self::faker()->boolean(
                            30
                        ) ? \App\Enum\MessageStatusEnum::UNREAD : \App\Enum\MessageStatusEnum::READ;
                        $recipient->message = $message;
                        $message->addRecipient($recipient);
                    }
                }
            });
    }
}
