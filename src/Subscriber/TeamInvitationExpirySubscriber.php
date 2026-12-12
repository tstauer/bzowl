<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Event\TeamInvitationCreatedEvent;
use App\Message\ExpireTeamInvitationMessage;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Sends a message for the moment a new invitation has expired. It waits in
 * the transport, so nothing has to search for expired invitations.
 */
final readonly class TeamInvitationExpirySubscriber
{
    /** So the invitation has expired for sure when the message arrives. */
    private const int MARGIN_SECONDS = 60;

    public function __construct(
        private MessageBusInterface $messageBus,
    ) {
    }

    #[AsEventListener]
    public function onInvitationCreated(TeamInvitationCreatedEvent $event): void
    {
        $seconds = max(0, $event->invitation->expiresAt->getTimestamp() - time()) + self::MARGIN_SECONDS;

        $this->messageBus->dispatch(
            new ExpireTeamInvitationMessage((int) $event->invitation->id),
            [new DelayStamp($seconds * 1000)],
        );
    }
}
