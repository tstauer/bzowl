<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Entity\MessageEntity;
use App\Event\TeamCaptainChangedEvent;
use App\Event\TeamMemberRemovedEvent;
use App\Service\MessageService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class TeamMemberNotificationSubscriber
{
    public function __construct(
        private MessageService $messageService,
    ) {
    }

    /**
     * Tells the removed member why they are teamless now. The captain sends
     * the private message, so the member can reply to them directly.
     */
    #[AsEventListener]
    public function onMemberRemoved(TeamMemberRemovedEvent $event): void
    {
        $message = new MessageEntity();
        $message->subject = sprintf('You were removed from %s', $event->team->name);
        $message->content = sprintf(
            '%s removed you from the team %s.',
            $event->removedBy->username,
            $event->team->name,
        );
        $message->addressedUsers->add($event->member);

        $this->messageService->createMessage($event->removedBy, $message);
    }

    /**
     * Tells both captains about the handover, except whoever made the change:
     * a captain handing over only messages the new captain, an admin messages
     * both. One message, so the recipients can reply to all.
     */
    #[AsEventListener]
    public function onCaptainChanged(TeamCaptainChangedEvent $event): void
    {
        $message = new MessageEntity();
        foreach ([$event->newCaptain, $event->previousCaptain] as $captain) {
            if ($captain->id !== $event->changedBy->id && !$message->addressedUsers->contains($captain)) {
                $message->addressedUsers->add($captain);
            }
        }

        if ($message->addressedUsers->isEmpty()) {
            return;
        }

        $message->subject = sprintf('New captain of %s', $event->team->name);
        $message->content = sprintf(
            '%s made %s captain of the team %s.',
            $event->changedBy->username,
            $event->newCaptain->username,
            $event->team->name,
        );

        $this->messageService->createMessage($event->changedBy, $message);
    }
}
