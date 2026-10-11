<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Entity\TeamInvitationEntity;
use App\Enum\DateStyleEnum;
use App\Event\TeamInvitationAcceptedEvent;
use App\Event\TeamInvitationCreatedEvent;
use App\Event\TeamInvitationDeclinedEvent;
use App\Service\DateTimeFormatter;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class TeamInvitationNotificationSubscriber
{
    public function __construct(
        private MailerInterface $mailer,
        private DateTimeFormatter $dateTimeFormatter,
    ) {
    }

    #[AsEventListener]
    public function onInvitationCreated(TeamInvitationCreatedEvent $event): void
    {
        $this->sendInvitationEmail($event->invitation);
    }

    #[AsEventListener]
    public function onInvitationAccepted(TeamInvitationAcceptedEvent $event): void
    {
        // TODO: Notify team owner that invitation was accepted
    }

    #[AsEventListener]
    public function onInvitationDeclined(TeamInvitationDeclinedEvent $event): void
    {
        // TODO: Notify team owner that invitation was declined
    }

    private function sendInvitationEmail(TeamInvitationEntity $invitation): void
    {
        // A placeholder. Before real e-mail goes out from here or anywhere else: active
        // accounts only, a setting to switch it off, and several messages in one e-mail.
        // An account that cannot log in cannot unsubscribe (docs/domain/messaging.md).
        // TODO: Customize email template and content
        $email = (new Email())
            ->to($invitation->invitedUser->username.'@example.com') // Replace with actual email field
            ->subject('Team Invitation: '.$invitation->team->name)
            ->text(
                sprintf(
                    "Hello %s,\n\n%s has invited you to join their team '%s'.\n\nExpires: %s\n\nAccept or decline the invitation in your dashboard.",
                    $invitation->invitedUser->username,
                    $invitation->inviter->username,
                    $invitation->team->name,
                    // No browser converts an email: write it in the recipient's zone, and say which.
                    $this->dateTimeFormatter->format($invitation->expiresAt, DateStyleEnum::FULL, $invitation->invitedUser->timezone),
                )
            );

        $this->mailer->send($email);
    }
}
