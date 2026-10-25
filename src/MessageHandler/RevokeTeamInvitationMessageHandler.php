<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationRevokedEvent;
use App\Message\RevokeTeamInvitationMessage;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Every refusal is unrecoverable: trying the same message again would give
 * the same answer, so it goes straight to the failed queue for the record.
 */
#[AsMessageHandler]
final readonly class RevokeTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(RevokeTeamInvitationMessage $message): void
    {
        $invitation = $this->entityManager->getRepository(TeamInvitationEntity::class)->find($message->invitationId);
        $revoker = $this->entityManager->getRepository(UserEntity::class)->find($message->revokerId);

        if (!$invitation || !$revoker) {
            throw new UnrecoverableMessageHandlingException('Invitation or revoker not found.');
        }

        // Validate: revoker is team owner
        if ($invitation->team->owner?->id !== $revoker->id) {
            throw new UnrecoverableMessageHandlingException('Only team owners can revoke invitations.');
        }

        // Validate: invitation is still pending
        if ($invitation->status !== InvitationStatusEnum::PENDING) {
            throw new UnrecoverableMessageHandlingException('Only pending invitations can be revoked.');
        }

        // Revoke invitation
        $invitation->status = InvitationStatusEnum::REVOKED;
        $invitation->respondedAt = new DateTimeImmutable();

        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationRevokedEvent($invitation));
    }
}
