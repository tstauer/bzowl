<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Entity\MessageEntity;
use App\Enum\UserStatusEnum;
use App\Event\UserBannedEvent;
use App\Service\MessageService;
use DateTimeZone;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class UserBanNotificationSubscriber
{
    public function __construct(
        private MessageService $messageService,
    ) {
    }

    /**
     * Tells the player why and until when. The admin sends it, so the player
     * can answer them. The time is in UTC: a message knows no reader's zone.
     */
    #[AsEventListener]
    public function onBanned(UserBannedEvent $event): void
    {
        $ban = $event->ban;
        if ($ban->user->status !== UserStatusEnum::ACTIVE) {
            return;
        }

        $end = $ban->endsAt?->setTimezone(new DateTimeZone('UTC'));
        $message = new MessageEntity();
        $message->subject = 'You are banned from league matches';
        $message->content = sprintf(
            "You are banned from league matches%s Reason: %s\n"
            . 'You can still log in and stay on your team. Answer this message if you have questions.',
            $end === null ? '. The ban has no end.' : ' until ' . $end->format('D, j M Y, H:i') . ' UTC.',
            $ban->reason,
        );
        $message->addressedUsers->add($ban->user);

        $this->messageService->createMessage($ban->createdBy, $message);
    }
}
