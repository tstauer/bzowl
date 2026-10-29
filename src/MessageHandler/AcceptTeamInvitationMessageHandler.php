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
 * An accept that already went through (a double click, or a message handled
 * again) is not a refusal: it ends quietly, without a second event.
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

        if (self::isAlreadyAccepted($invitation, $user)) {
            $this->logAlreadyAccepted($invitation, $user);

            return;
        }

        // Validate: invitation is still pending and not expired
        if (!$invitation->isPending()) {
            throw new UnrecoverableMessageHandlingException('This invitation is no longer valid.');
        }

        // Validate: user is still teamless
        if ($user->team !== null) {
            throw new UnrecoverableMessageHandlingException('You are already in a team.');
        }

        $event = $this->entityManager->wrapInTransaction(function () use ($invitation, $user): TeamInvitationAcceptedEvent|TeamInvitationWithdrawnEvent|null {
            // Deactivating the team and a second accept of the same invitation
            // lock the same row. Whoever comes second waits, reloads, and sees
            // the other's change: nobody joins a team in the moment it is
            // deactivated, and nobody is accepted twice. The lock comes first:
            // on MySQL the first plain read fixes what the transaction sees.
            $this->entityManager->refresh($invitation->team, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($invitation);
            $this->entityManager->refresh($user);

            if (self::isAlreadyAccepted($invitation, $user)) {
                return null;
            }

            if ($invitation->team->isDeactivated) {
                // Deleted like the cleanup on deactivation does: nothing
                // shows an invitation once it is no longer open.
                $this->entityManager->remove($invitation);

                return new TeamInvitationWithdrawnEvent($invitation);
            }

            $invitation->status = InvitationStatusEnum::ACCEPTED;
            $invitation->respondedAt = new DateTimeImmutable();
            $user->team = $invitation->team;

            return new TeamInvitationAcceptedEvent($invitation);
        });

        if ($event === null) {
            $this->logAlreadyAccepted($invitation, $user);

            return;
        }

        if ($event instanceof TeamInvitationWithdrawnEvent) {
            $this->logger->notice('Invitation {invitationId} to deactivated team {teamName} withdrawn instead of accepted', [
                'invitationId' => $invitation->id,
                'teamName' => $invitation->team->name,
                'teamId' => $invitation->team->id,
                'userId' => $user->id,
            ]);
        }

        $this->eventDispatcher->dispatch($event);
    }

    /**
     * Only this exact outcome counts as done: a player who accepted and has
     * left the team since is not put back by a late repeat.
     */
    private static function isAlreadyAccepted(TeamInvitationEntity $invitation, UserEntity $user): bool
    {
        return $invitation->status === InvitationStatusEnum::ACCEPTED && $user->team === $invitation->team;
    }

    private function logAlreadyAccepted(TeamInvitationEntity $invitation, UserEntity $user): void
    {
        $this->logger->info('Invitation {invitationId} was already accepted; nothing to do', [
            'invitationId' => $invitation->id,
            'teamId' => $invitation->team->id,
            'userId' => $user->id,
        ]);
    }
}
