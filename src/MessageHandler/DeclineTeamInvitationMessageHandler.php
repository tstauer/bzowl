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
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Every refusal is unrecoverable: trying the same message again would give
 * the same answer, so it goes straight to the failed queue for the record.
 * A decline that already went through (a double click, or a message handled
 * again) is not a refusal: it ends quietly, without a second event.
 */
#[AsMessageHandler]
final readonly class DeclineTeamInvitationMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeclineTeamInvitationMessage $message): void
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

        if ($invitation->status === InvitationStatusEnum::DECLINED) {
            $this->logger->info('Invitation {invitationId} was already declined; nothing to do', [
                'invitationId' => $invitation->id,
                'userId' => $user->id,
            ]);

            return;
        }

        // Validate: invitation is still pending
        if (!$invitation->isPending()) {
            throw new UnrecoverableMessageHandlingException('This invitation is no longer valid.');
        }

        // Decline invitation
        $invitation->status = InvitationStatusEnum::DECLINED;
        $invitation->respondedAt = new DateTimeImmutable();

        $this->entityManager->flush();

        $this->eventDispatcher->dispatch(new TeamInvitationDeclinedEvent($invitation));
    }
}
