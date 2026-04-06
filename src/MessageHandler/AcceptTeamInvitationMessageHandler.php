<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationAcceptedEvent;
use App\Message\AcceptTeamInvitationMessage;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsMessageHandler]
final readonly class AcceptTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(AcceptTeamInvitationMessage $message): void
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

        // Validate: invitation is still pending and not expired
        if (!$invitation->isPending()) {
            throw new RuntimeException('This invitation is no longer valid.');
        }

        // Validate: user is still teamless
        if ($user->team !== null) {
            throw new RuntimeException('You are already in a team.');
        }

        // Accept invitation
        $invitation->status = InvitationStatusEnum::ACCEPTED;
        $invitation->respondedAt = new DateTimeImmutable();

        // Add user to team
        $user->team = $invitation->team;

        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationAcceptedEvent($invitation));
    }
}
