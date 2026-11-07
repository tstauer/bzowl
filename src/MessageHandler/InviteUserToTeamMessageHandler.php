<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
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
 * a message handled again), or a player who is on the team already, is not a
 * refusal: it ends quietly, without an invitation or event.
 *
 * A player on another team may be invited too: whether they can join is
 * decided when they accept.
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

        $outcome = $this->entityManager->wrapInTransaction(function () use ($team, $invitedUser, $inviter): TeamInvitationEntity|UnrecoverableMessageHandlingException|null {
            // Two invitations for the same player at the same moment: the
            // second waits here until the first is saved, and then finds it.
            // Deactivating locks the same row. The player is read again after
            // the lock: they may have joined this team on the website meanwhile.
            $this->entityManager->refresh($team, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($invitedUser);

            // Thrown after the transaction: Doctrine closes the entity manager
            // when the transaction throws.
            if ($team->isDeactivated) {
                return new UnrecoverableMessageHandlingException('The team is deactivated.');
            }

            // Only active players, as the player page offers it; read after
            // the refresh, since an admin may have disabled them meanwhile.
            if ($invitedUser->status !== UserStatusEnum::ACTIVE) {
                return new UnrecoverableMessageHandlingException('The invited player is not active.');
            }

            if ($invitedUser->team === $team) {
                $this->logNothingToDo('Player {invitedUserId} is on team {teamId} already; nothing to do', $team, $invitedUser, $inviter);

                return null;
            }

            // Already invited (a double click, or a message handled again).
            if ($this->invitationRepository->hasPendingInvitation($team, $invitedUser)) {
                $this->logNothingToDo('Team {teamId} already invited user {invitedUserId}; nothing to do', $team, $invitedUser, $inviter);

                return null;
            }

            $invitation = new TeamInvitationEntity();
            $invitation->team = $team;
            $invitation->invitedUser = $invitedUser;
            $invitation->inviter = $inviter;
            $this->entityManager->persist($invitation);

            return $invitation;
        });

        if ($outcome instanceof UnrecoverableMessageHandlingException) {
            throw $outcome;
        }

        if ($outcome !== null) {
            $this->eventDispatcher->dispatch(new TeamInvitationCreatedEvent($outcome));
        }
    }

    private function logNothingToDo(string $logMessage, TeamEntity $team, UserEntity $invitedUser, UserEntity $inviter): void
    {
        $this->logger->info($logMessage, [
            'teamId' => $team->id,
            'invitedUserId' => $invitedUser->id,
            'inviterId' => $inviter->id,
        ]);
    }
}
