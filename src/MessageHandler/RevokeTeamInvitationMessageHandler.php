<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Event\TeamInvitationRevokedEvent;
use App\Message\RevokeTeamInvitationMessage;
use DateTimeImmutable;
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
 * An invitation that is already revoked or gone (a double click, a message
 * handled again, or a team deactivation that deleted it) is not a refusal: the
 * revoke ends quietly, without a second event.
 */
#[AsMessageHandler]
final readonly class RevokeTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private UserAuthorizationCheckerInterface $authorizationChecker,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RevokeTeamInvitationMessage $message): void
    {
        $invitation = $this->entityManager->getRepository(TeamInvitationEntity::class)->find($message->invitationId);
        $revoker = $this->entityManager->getRepository(UserEntity::class)->find($message->revokerId);

        if (!$invitation || $invitation->status === InvitationStatusEnum::REVOKED) {
            $this->logger->info('Invitation {invitationId} is already revoked or gone; nothing to do', [
                'invitationId' => $message->invitationId,
                'revokerId' => $message->revokerId,
            ]);

            return;
        }

        if (!$revoker) {
            throw new UnrecoverableMessageHandlingException('Revoker not found.');
        }

        // Validate: invitation is still pending
        if ($invitation->status !== InvitationStatusEnum::PENDING) {
            throw new UnrecoverableMessageHandlingException('Only pending invitations can be revoked.');
        }

        // Asks the same voter as the Revoke button, so the website and the
        // worker always agree on who may revoke. The reasons of a "no" end up
        // in the failed queue.
        $decision = new AccessDecision();
        if (!$this->authorizationChecker->isGrantedForUser($revoker, PermissionEnum::TEAM_INVITATION_REVOKE->value, $invitation, $decision)) {
            throw new UnrecoverableMessageHandlingException($decision->getMessage());
        }

        // Revoke invitation
        $invitation->status = InvitationStatusEnum::REVOKED;
        $invitation->respondedAt = new DateTimeImmutable();

        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationRevokedEvent($invitation));
    }
}
