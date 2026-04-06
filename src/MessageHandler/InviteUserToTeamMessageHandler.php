<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Event\TeamInvitationCreatedEvent;
use App\Message\InviteUserToTeamMessage;
use App\Repository\TeamInvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsMessageHandler]
final readonly class InviteUserToTeamMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamInvitationRepository $invitationRepository,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(InviteUserToTeamMessage $message): void
    {
        $team = $this->entityManager->getRepository(TeamEntity::class)->find($message->teamId);
        $invitedUser = $this->entityManager->getRepository(UserEntity::class)->find($message->invitedUserId);
        $inviter = $this->entityManager->getRepository(UserEntity::class)->find($message->inviterId);

        if (!$team || !$invitedUser || !$inviter) {
            throw new RuntimeException('Team, invited user, or inviter not found.');
        }

        // Validate: inviter is a team member with invite permission
        if ($inviter->team?->id !== $team->id) {
            throw new RuntimeException('Only team members can send invitations.');
        }
        if (!$inviter->isTeamOwner($team) && !$inviter->hasPermission(PermissionEnum::TEAM_INVITE_CREATE->value)) {
            throw new RuntimeException('You do not have permission to send invitations.');
        }

        // Validate: user is teamless
        if ($invitedUser->team !== null) {
            throw new RuntimeException('User is already in a team.');
        }

        // Validate: no pending invitation exists
        if ($this->invitationRepository->hasPendingInvitation($team, $invitedUser)) {
            throw new RuntimeException('An active invitation already exists for this user.');
        }

        // Create invitation
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->invitedUser = $invitedUser;
        $invitation->inviter = $inviter;

        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationCreatedEvent($invitation));
    }
}
