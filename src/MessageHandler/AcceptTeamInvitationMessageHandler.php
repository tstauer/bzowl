<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationAcceptedEvent;
use App\Event\TeamInvitationWithdrawnEvent;
use App\Message\AcceptTeamInvitationMessage;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Every refusal is unrecoverable: trying the same message again would give
 * the same answer, so it goes straight to the failed queue for the record.
 */
#[AsMessageHandler]
final readonly class AcceptTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(AcceptTeamInvitationMessage $message): void
    {
        $invitation = $this->entityManager->getRepository(TeamInvitationEntity::class)->find($message->invitationId);
        $user = $this->entityManager->getRepository(UserEntity::class)->find($message->userId);

        if (!$invitation || !$user) {
            throw new UnrecoverableMessageHandlingException('Invitation or user not found.');
        }

        // Validate: invitation is for this user
        if ($invitation->invitedUser->id !== $user->id) {
            throw new UnrecoverableMessageHandlingException('This invitation is not for you.');
        }

        // Validate: invitation is still pending and not expired
        if (!$invitation->isPending()) {
            throw new UnrecoverableMessageHandlingException('This invitation is no longer valid.');
        }

        // Validate: user is still teamless
        if ($user->team !== null) {
            throw new UnrecoverableMessageHandlingException('You are already in a team.');
        }

        $accepted = $this->entityManager->wrapInTransaction(function () use ($invitation, $user): bool {
            // Deactivating a team locks the same row. Whoever comes second
            // waits and then sees the other's change, so nobody joins a team
            // in the moment it is deactivated.
            $this->entityManager->refresh($invitation->team, LockMode::PESSIMISTIC_WRITE);

            if ($invitation->team->isDeactivated) {
                // Deleted like the cleanup on deactivation does: marking it
                // revoked would clash with an older revoked invitation to
                // the same player (unique key on team, player, and status).
                $this->entityManager->remove($invitation);

                return false;
            }

            $invitation->status = InvitationStatusEnum::ACCEPTED;
            $invitation->respondedAt = new DateTimeImmutable();
            $user->team = $invitation->team;

            return true;
        });

        if (!$accepted) {
            $this->logger->notice('Invitation {invitationId} to deactivated team {teamName} withdrawn instead of accepted', [
                'invitationId' => $invitation->id,
                'teamName' => $invitation->team->name,
                'teamId' => $invitation->team->id,
                'userId' => $user->id,
            ]);
            $this->eventDispatcher->dispatch(new TeamInvitationWithdrawnEvent($invitation));

            return;
        }

        $this->eventDispatcher->dispatch(new TeamInvitationAcceptedEvent($invitation));
    }
}
