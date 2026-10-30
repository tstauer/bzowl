<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Event\TeamInvitationAcceptedEvent;
use App\Event\TeamInvitationWithdrawnEvent;
use App\Message\AcceptTeamInvitationMessage;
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
 * An accept that already went through (a double click, or a message handled
 * again), or whose invitation is gone, is not a refusal: it ends quietly,
 * without an event.
 */
#[AsMessageHandler]
final readonly class AcceptTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TeamInvitationRepository $invitationRepository,
        private EventDispatcherInterface $eventDispatcher,
        private UserAuthorizationCheckerInterface $authorizationChecker,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(AcceptTeamInvitationMessage $message): void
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

        // Before anything else: nobody may accept, or withdraw, an invitation
        // meant for someone else.
        if ($invitation->invitedUser->id !== $user->id) {
            throw new UnrecoverableMessageHandlingException('This invitation is not for you.');
        }

        if (self::isAlreadyAccepted($invitation, $user)) {
            $this->logAlreadyAccepted($invitation, $user);

            return;
        }

        $outcome = $this->entityManager->wrapInTransaction(function () use ($message, $invitation, $user): TeamInvitationAcceptedEvent|TeamInvitationWithdrawnEvent|UnrecoverableMessageHandlingException|null {
            // Declining, revoking, a second accept, and deactivating lock the
            // team row, so whoever comes second waits here and then reads what
            // the first saved. The cleanup after deactivating deletes without
            // the lock, so the invitation may be gone. Joining another team on
            // the website does not touch this team, so the player's row is
            // locked too. Team first, then player, everywhere, so two of them
            // never wait for each other in a circle. The locks come first: on
            // MySQL the first plain read fixes what the transaction sees.
            $this->entityManager->refresh($invitation->team, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $invitation = $this->invitationRepository->findFresh($message->invitationId);

            if ($invitation === null) {
                $this->logGone($message);

                return null;
            }

            if (self::isAlreadyAccepted($invitation, $user)) {
                $this->logAlreadyAccepted($invitation, $user);

                return null;
            }

            if ($invitation->isPending() && $invitation->team->isDeactivated) {
                // Deleted like the cleanup on deactivation does: nothing
                // shows an invitation once it is no longer open.
                $this->entityManager->remove($invitation);

                return new TeamInvitationWithdrawnEvent($invitation);
            }

            // The same voter as the Accept button, so the website and the
            // worker always agree. Thrown after the transaction: Doctrine
            // closes the entity manager when the transaction throws.
            $decision = new AccessDecision();
            if (!$this->authorizationChecker->isGrantedForUser($user, PermissionEnum::TEAM_INVITATION_ACCEPT->value, $invitation, $decision)) {
                return new UnrecoverableMessageHandlingException($decision->getMessage());
            }

            $invitation->status = InvitationStatusEnum::ACCEPTED;
            $invitation->respondedAt = new DateTimeImmutable();
            $user->team = $invitation->team;

            return new TeamInvitationAcceptedEvent($invitation);
        });

        if ($outcome instanceof UnrecoverableMessageHandlingException) {
            throw $outcome;
        }

        if ($outcome === null) {
            return;
        }

        if ($outcome instanceof TeamInvitationWithdrawnEvent) {
            // Doctrine has cleared the deleted invitation's id by now.
            $this->logger->notice('Invitation {invitationId} to deactivated team {teamName} withdrawn instead of accepted', [
                'invitationId' => $message->invitationId,
                'teamName' => $outcome->invitation->team->name,
                'teamId' => $outcome->invitation->team->id,
                'userId' => $user->id,
            ]);
        }

        $this->eventDispatcher->dispatch($outcome);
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

    /**
     * Deleted after the click: by the cleanup on deactivating the team, or by
     * a first accept that withdrew it. A notice, not info: it also catches an
     * id that never existed.
     */
    private function logGone(AcceptTeamInvitationMessage $message): void
    {
        $this->logger->notice('Invitation {invitationId} is gone; nothing to accept', [
            'invitationId' => $message->invitationId,
            'userId' => $message->userId,
        ]);
    }
}
