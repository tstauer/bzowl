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
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Every refusal is unrecoverable: trying the same message again would give
 * the same answer, so it goes straight to the failed queue for the record.
 * An invitation the team already has open for the player (a double click, or
 * a message handled again) is not a refusal: it ends quietly, without a second
 * invitation or event.
 */
#[AsMessageHandler]
final readonly class InviteUserToTeamMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamInvitationRepository $invitationRepository,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(InviteUserToTeamMessage $message): void
    {
        $team = $this->entityManager->getRepository(TeamEntity::class)->find($message->teamId);
        $invitedUser = $this->entityManager->getRepository(UserEntity::class)->find($message->invitedUserId);
        $inviter = $this->entityManager->getRepository(UserEntity::class)->find($message->inviterId);

        if (!$team || !$invitedUser || !$inviter) {
            throw new UnrecoverableMessageHandlingException('Team, invited user, or inviter not found.');
        }

        // Validate: inviter is a team member with invite permission
        if ($inviter->team?->id !== $team->id) {
            throw new UnrecoverableMessageHandlingException('Only team members can send invitations.');
        }
        if (!$inviter->isTeamOwner($team) && !$inviter->hasPermission(PermissionEnum::TEAM_INVITE_CREATE->value)) {
            throw new UnrecoverableMessageHandlingException('You do not have permission to send invitations.');
        }

        // Validate: user is teamless
        if ($invitedUser->team !== null) {
            throw new UnrecoverableMessageHandlingException('User is already in a team.');
        }

        $invitation = $this->entityManager->wrapInTransaction(function () use ($team, $invitedUser, $inviter): ?TeamInvitationEntity {
            // Two invitations for the same player at the same moment: the
            // second waits here until the first is saved, and then finds it.
            // Accepting and deactivating lock the same row.
            $this->entityManager->refresh($team, LockMode::PESSIMISTIC_WRITE);

            // Already invited (a double click, or a message handled again):
            // nothing to do.
            if ($this->invitationRepository->hasPendingInvitation($team, $invitedUser)) {
                return null;
            }

            $invitation = new TeamInvitationEntity();
            $invitation->team = $team;
            $invitation->invitedUser = $invitedUser;
            $invitation->inviter = $inviter;
            $this->entityManager->persist($invitation);

            return $invitation;
        });

        if ($invitation === null) {
            $this->logger->info('Team {teamId} already invited user {invitedUserId}; nothing to do', [
                'teamId' => $team->id,
                'invitedUserId' => $invitedUser->id,
                'inviterId' => $inviter->id,
            ]);

            return;
        }

        $this->eventDispatcher->dispatch(new TeamInvitationCreatedEvent($invitation));
    }
}
