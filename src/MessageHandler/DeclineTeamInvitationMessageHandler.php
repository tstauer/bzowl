<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationDeclinedEvent;
use App\Message\DeclineTeamInvitationMessage;
use App\Repository\TeamInvitationRepository;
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
 * An invitation that is already over (declined twice, revoked, expired, or
 * gone) is not a refusal: the player wanted it off the table, and it is, so
 * the decline ends quietly, without an event.
 */
#[AsMessageHandler]
final readonly class DeclineTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamInvitationRepository $invitationRepository,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeclineTeamInvitationMessage $message): void
    {
        $invitation = $this->invitationRepository->find($message->invitationId);
        if (!$invitation) {
            $this->logGone($message);

            return;
        }

        $user = $this->entityManager->getRepository(UserEntity::class)->find($message->userId);
        if (!$user) {
            throw new UnrecoverableMessageHandlingException('User not found.');
        }

        if ($invitation->invitedUser->id !== $user->id) {
            throw new UnrecoverableMessageHandlingException('This invitation is not for you.');
        }

        if (self::isAlreadyOver($invitation)) {
            $this->logAlreadyOver($invitation);

            return;
        }

        $outcome = $this->entityManager->wrapInTransaction(function () use ($message, $invitation): TeamInvitationDeclinedEvent|UnrecoverableMessageHandlingException|null {
            // Accepting, revoking, and deactivating lock the same team row,
            // so a decline that comes second waits here and then reads what
            // the other one saved. The cleanup after deactivating deletes
            // without the lock, so the invitation may be gone.
            $this->entityManager->refresh($invitation->team, LockMode::PESSIMISTIC_WRITE);
            $invitation = $this->invitationRepository->findFresh($message->invitationId);

            if ($invitation === null) {
                $this->logGone($message);

                return null;
            }

            if (self::isAlreadyOver($invitation)) {
                $this->logAlreadyOver($invitation);

                return null;
            }

            // Accepted: the player is on the team now. Thrown after the
            // transaction: Doctrine closes the entity manager when it throws.
            if (!$invitation->isPending()) {
                return new UnrecoverableMessageHandlingException('This invitation is no longer valid.');
            }

            $invitation->status = InvitationStatusEnum::DECLINED;
            $invitation->respondedAt = new DateTimeImmutable();

            return new TeamInvitationDeclinedEvent($invitation);
        });

        if ($outcome instanceof UnrecoverableMessageHandlingException) {
            throw $outcome;
        }

        if ($outcome !== null) {
            $this->eventDispatcher->dispatch($outcome);
        }
    }

    /**
     * Ended without the player joining: declined, revoked, or expired.
     */
    private static function isAlreadyOver(TeamInvitationEntity $invitation): bool
    {
        return match ($invitation->status) {
            InvitationStatusEnum::DECLINED, InvitationStatusEnum::REVOKED => true,
            InvitationStatusEnum::PENDING => $invitation->isExpired(),
            InvitationStatusEnum::ACCEPTED => false,
        };
    }

    private function logAlreadyOver(TeamInvitationEntity $invitation): void
    {
        $this->logger->info('Invitation {invitationId} is already over; nothing to decline', [
            'invitationId' => $invitation->id,
            'status' => $invitation->status->value,
            'expired' => $invitation->isExpired(),
            'userId' => $invitation->invitedUser->id,
        ]);
    }

    /**
     * Deleted after the click, for example by the cleanup on deactivating the
     * team. A notice, not info: it also catches an id that never existed.
     */
    private function logGone(DeclineTeamInvitationMessage $message): void
    {
        $this->logger->notice('Invitation {invitationId} is gone; nothing to decline', [
            'invitationId' => $message->invitationId,
            'userId' => $message->userId,
        ]);
    }
}
