<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Message\InviteUserToTeamMessage;
use App\Repository\TeamInvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final readonly class InviteUserToTeamMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamInvitationRepository $invitationRepository,
        private MailerInterface $mailer,
    ) {}

    public function __invoke(InviteUserToTeamMessage $message): void
    {
        $team = $this->entityManager->getRepository(TeamEntity::class)->find($message->teamId);
        $invitedUser = $this->entityManager->getRepository(UserEntity::class)->find($message->invitedUserId);
        $inviter = $this->entityManager->getRepository(UserEntity::class)->find($message->inviterId);

        if (!$team || !$invitedUser || !$inviter) {
            throw new \RuntimeException('Team, invited user, or inviter not found.');
        }

        // Validate: inviter is team owner
        if ($team->owner?->id !== $inviter->id) {
            throw new \RuntimeException('Only team owners can send invitations.');
        }

        // Validate: user is teamless
        if ($invitedUser->team !== null) {
            throw new \RuntimeException('User is already in a team.');
        }

        // Validate: no pending invitation exists
        if ($this->invitationRepository->hasPendingInvitation($team, $invitedUser)) {
            throw new \RuntimeException('An active invitation already exists for this user.');
        }

        // Create invitation
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->invitedUser = $invitedUser;
        $invitation->inviter = $inviter;

        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        // Send email notification
        $this->sendInvitationEmail($invitation);
    }

    private function sendInvitationEmail(TeamInvitationEntity $invitation): void
    {
        // TODO: Customize email template and content
        $email = (new Email())
            ->to($invitation->invitedUser->username . '@example.com') // Replace with actual email field
            ->subject('Team Invitation: ' . $invitation->team->name)
            ->text(sprintf(
                "Hello %s,\n\n%s has invited you to join their team '%s'.\n\nExpires: %s\n\nAccept or decline the invitation in your dashboard.",
                $invitation->invitedUser->username,
                $invitation->inviter->username,
                $invitation->team->name,
                $invitation->expiresAt->format('Y-m-d H:i')
            ));

        $this->mailer->send($email);
    }
}
