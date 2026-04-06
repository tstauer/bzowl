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
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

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
            throw new RuntimeException('Invitation or revoker not found.');
        }

        // Validate: revoker is team owner
        if ($invitation->team->owner?->id !== $revoker->id) {
            throw new RuntimeException('Only team owners can revoke invitations.');
        }

        // Validate: invitation is still pending
        if ($invitation->status !== InvitationStatusEnum::PENDING) {
            throw new RuntimeException('Only pending invitations can be revoked.');
        }

        // Revoke invitation
        $invitation->status = InvitationStatusEnum::REVOKED;
        $invitation->respondedAt = new DateTimeImmutable();

        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationRevokedEvent($invitation));
    }
}
