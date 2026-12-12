<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Entity\MessageEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\DateStyleEnum;
use App\Enum\UserStatusEnum;
use App\Event\TeamInvitationAcceptedEvent;
use App\Event\TeamInvitationCreatedEvent;
use App\Event\TeamInvitationDeclinedEvent;
use App\Event\TeamInvitationExpiredEvent;
use App\Event\TeamInvitationWithdrawnEvent;
use App\Service\DateTimeFormatter;
use App\Service\MessageService;
use App\Service\SiteUrlGenerator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class TeamInvitationNotificationSubscriber
{
    public function __construct(
        private MailerInterface $mailer,
        private DateTimeFormatter $dateTimeFormatter,
        private MessageService $messageService,
        private SiteUrlGenerator $siteUrls,
        #[Autowire(env: 'MAILER_DSN')]
        private string $mailerDsn,
    ) {
    }

    #[AsEventListener]
    public function onInvitationCreated(TeamInvitationCreatedEvent $event): void
    {
        $this->sendInvitationMessage($event->invitation, $event->note);
        $this->sendInvitationEmail($event->invitation);
    }

    #[AsEventListener]
    public function onInvitationAccepted(TeamInvitationAcceptedEvent $event): void
    {
        // TODO: Notify team owner that invitation was accepted
    }

    /**
     * The inviter learns that the player said no, and the captain too when
     * someone else invited (the user, 2026-11-07). The player sends it, as
     * every notice here comes from the one who acted, so the inviter can
     * answer them.
     */
    #[AsEventListener]
    public function onInvitationDeclined(TeamInvitationDeclinedEvent $event): void
    {
        $invitation = $event->invitation;
        $player = $invitation->invitedUser->username;
        $team = $invitation->team->name;

        $this->sendDeclineMessage($invitation, $invitation->inviter, sprintf('%s declined your invitation to %s', $player, $team));

        $captain = $invitation->team->owner;
        if ($captain !== null && $captain->id !== $invitation->inviter->id) {
            $this->sendDeclineMessage($invitation, $captain, sprintf("%s declined %s's invitation to %s", $player, $invitation->inviter->username, $team));
        }
    }

    private function sendDeclineMessage(TeamInvitationEntity $invitation, UserEntity $recipient, string $what): void
    {
        $message = new MessageEntity();
        $message->subject = $what;
        $message->content = $what . '.';
        $message->addressedUsers->add($recipient);

        $this->messageService->createMessage($invitation->invitedUser, $message);
    }

    /**
     * The inviter learns that nobody answered, and the captain too when
     * someone else invited. The league sends it, as nobody acted.
     */
    #[AsEventListener]
    public function onInvitationExpired(TeamInvitationExpiredEvent $event): void
    {
        $invitation = $event->invitation;
        $this->sendExpiryMessage($invitation, $invitation->inviter, 'Your');

        $captain = $invitation->team->owner;
        if ($captain !== null && $captain->id !== $invitation->inviter->id) {
            $this->sendExpiryMessage($invitation, $captain, $invitation->inviter->username . "'s");
        }
    }

    private function sendExpiryMessage(TeamInvitationEntity $invitation, UserEntity $recipient, string $whose): void
    {
        $player = $invitation->invitedUser;
        $what = sprintf('%s invitation to %s', $whose, $player->username);
        $message = new MessageEntity();
        $message->subject = $what . ' expired';
        $message->content = sprintf(
            '%s for %s expired after %d days without an answer.',
            $what,
            $invitation->team->name,
            TeamInvitationEntity::VALID_DAYS,
        );
        // Only to who still can: on the team, and the player's account is active.
        if ($recipient->team === $invitation->team && $player->status === UserStatusEnum::ACTIVE) {
            $message->content .= "\n\nYou can invite them again from their page:\n"
                . $this->siteUrls->generate('app_user_show', ['id' => $player->id]);
        }
        $message->addressedUsers->add($recipient);

        $this->messageService->createMessage(null, $message);
    }

    /**
     * Tells the player why they did not join: the team was deactivated while
     * they accepted. The inviter sends it, so the player can ask them.
     */
    #[AsEventListener]
    public function onInvitationWithdrawn(TeamInvitationWithdrawnEvent $event): void
    {
        $team = $event->invitation->team;
        $message = new MessageEntity();
        $message->subject = sprintf('%s was deactivated', $team->name);
        $message->content = sprintf(
            '%s has been deactivated, so you could not join it. It no longer plays in the league. You can join another team or start your own.',
            $team->name,
        );
        $message->addressedUsers->add($event->invitation->invitedUser);

        $this->messageService->createMessage($event->invitation->inviter, $message);
    }

    /**
     * The player answers on the team page, so the message leads there. The
     * inviter sends it, so the player can ask them about the team.
     */
    private function sendInvitationMessage(TeamInvitationEntity $invitation, string $note): void
    {
        $what = sprintf('%s invited you to %s', $invitation->inviter->username, $invitation->team->name);
        $message = new MessageEntity();
        $message->subject = $what;
        // The note as typed, between the facts and the way to answer: messages are plain text.
        $message->content = sprintf(
            "%s. The invitation expires on %s.\n\n%sTo accept or decline, open the team page:\n%s",
            $what,
            $this->expiry($invitation),
            $note === '' ? '' : $note . "\n\n",
            $this->invitationUrl($invitation),
        );
        $message->addressedUsers->add($invitation->invitedUser);

        $this->messageService->createMessage($invitation->inviter, $message);
    }

    private function sendInvitationEmail(TeamInvitationEntity $invitation): void
    {
        // No mail server: the e-mail would only fail in the worker.
        if ($this->mailerDsn === '' || str_starts_with($this->mailerDsn, 'null:')) {
            return;
        }

        // A placeholder: no player has an address yet. Before real e-mail goes out from
        // here or anywhere else: only to players who asked for it, active accounts only,
        // and several messages in one e-mail (docs/domain/messaging.md).
        // TODO: Customize email template and content
        $email = (new Email())
            ->to($invitation->invitedUser->username.'@example.com') // Replace with actual email field
            ->subject('Team Invitation: '.$invitation->team->name)
            ->text(
                sprintf(
                    "Hello %s,\n\n%s has invited you to join their team '%s'.\n\nExpires: %s\n\nAccept or decline the invitation on the team page:\n%s",
                    $invitation->invitedUser->username,
                    $invitation->inviter->username,
                    $invitation->team->name,
                    // No browser converts an email: write it in the recipient's zone, and say which.
                    $this->expiry($invitation),
                    $this->invitationUrl($invitation),
                )
            );

        $this->mailer->send($email);
    }

    /** No browser converts a message: the recipient's zone, and it says which. */
    private function expiry(TeamInvitationEntity $invitation): string
    {
        return $this->dateTimeFormatter->format($invitation->expiresAt, DateStyleEnum::FULL, $invitation->invitedUser->timezone);
    }

    /** The notice on the inviting team's page (TeamController::invitationNotice). */
    private function invitationUrl(TeamInvitationEntity $invitation): string
    {
        return $this->siteUrls->generate('app_team_show', ['id' => $invitation->team->id, '_fragment' => 'invitation']);
    }
}
