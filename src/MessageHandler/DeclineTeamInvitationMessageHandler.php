<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationDeclinedEvent;
use App\Message\DeclineTeamInvitationMessage;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsMessageHandler]
final readonly class DeclineTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(DeclineTeamInvitationMessage $message): void
    {
        $invitation = $this->entityManager->getRepository(TeamInvitationEntity::class)->find($message->invitationId);
        $user = $this->entityManager->getRepository(UserEntity::class)->find($message->userId);

        if (!$invitation || !$user) {
            throw new RuntimeException('Invitation or user not found.');
        }

        // Validate: invitation is for this user
        if ($invitation->invitedUser->id !== $user->id) {
            throw new RuntimeException('This invitation is not for you.');
        }

        // Validate: invitation is still pending
        if (!$invitation->isPending()) {
            throw new RuntimeException('This invitation is no longer valid.');
        }

        // Decline invitation
        $invitation->status = InvitationStatusEnum::DECLINED;
        $invitation->respondedAt = new DateTimeImmutable();

        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationDeclinedEvent($invitation));
    }
}
