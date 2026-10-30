<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Event\TeamInvitationRevokedEvent;
use App\Message\RevokeTeamInvitationMessage;
use App\Repository\TeamInvitationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\UserAuthorizationCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Every refusal is unrecoverable: trying the same message again would give
 * the same answer, so it goes straight to the failed queue for the record.
 * An invitation that is already over (revoked twice, declined, or gone after
 * a team deactivation deleted it) is not a refusal: it is off the table
 * either way, so the revoke ends quietly, without an event.
 */
#[AsMessageHandler]
final readonly class RevokeTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamInvitationRepository $invitationRepository,
        private EventDispatcherInterface $eventDispatcher,
        private UserAuthorizationCheckerInterface $authorizationChecker,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RevokeTeamInvitationMessage $message): void
    {
        $invitation = $this->invitationRepository->find($message->invitationId);
        if (!$invitation || self::isAlreadyOver($invitation)) {
            $this->logAlreadyOver($message, $invitation);

            return;
        }

        $revoker = $this->entityManager->getRepository(UserEntity::class)->find($message->revokerId);
        if (!$revoker) {
            throw new UnrecoverableMessageHandlingException('Revoker not found.');
        }

        $outcome = $this->entityManager->wrapInTransaction(function () use ($message, $invitation, $revoker): TeamInvitationRevokedEvent|UnrecoverableMessageHandlingException|null {
            // Accepting, declining, and deactivating lock the same team row,
            // so a revoke that comes second waits here and then reads what
            // the other one saved. The cleanup after deactivating deletes
            // without the lock, so the invitation may be gone.
            $this->entityManager->refresh($invitation->team, LockMode::PESSIMISTIC_WRITE);
            $invitation = $this->invitationRepository->findFresh($message->invitationId);

            if ($invitation === null || self::isAlreadyOver($invitation)) {
                $this->logAlreadyOver($message, $invitation);

                return null;
            }

            // Accepted: the player is on the team now. Thrown after the
            // transaction: Doctrine closes the entity manager when it throws.
            if ($invitation->status !== InvitationStatusEnum::PENDING) {
                return new UnrecoverableMessageHandlingException('Only pending invitations can be revoked.');
            }

            // Asks the same voter as the Revoke button, so the website and the
            // worker always agree on who may revoke. The reasons of a "no" end
            // up in the failed queue.
            $decision = new AccessDecision();
            if (!$this->authorizationChecker->isGrantedForUser($revoker, PermissionEnum::TEAM_INVITATION_REVOKE->value, $invitation, $decision)) {
                return new UnrecoverableMessageHandlingException($decision->getMessage());
            }

            $invitation->status = InvitationStatusEnum::REVOKED;
            $invitation->respondedAt = new DateTimeImmutable();

            return new TeamInvitationRevokedEvent($invitation);
        });

        if ($outcome instanceof UnrecoverableMessageHandlingException) {
            throw $outcome;
        }

        if ($outcome !== null) {
            $this->eventDispatcher->dispatch($outcome);
        }
    }

    /**
     * Ended without the player joining: revoked or declined.
     */
    private static function isAlreadyOver(TeamInvitationEntity $invitation): bool
    {
        return $invitation->status === InvitationStatusEnum::REVOKED || $invitation->status === InvitationStatusEnum::DECLINED;
    }

    private function logAlreadyOver(RevokeTeamInvitationMessage $message, ?TeamInvitationEntity $invitation): void
    {
        $this->logger->info('Invitation {invitationId} is already over or gone; nothing to revoke', [
            'invitationId' => $message->invitationId,
            'status' => $invitation?->status->value,
            'revokerId' => $message->revokerId,
        ]);
    }
}
