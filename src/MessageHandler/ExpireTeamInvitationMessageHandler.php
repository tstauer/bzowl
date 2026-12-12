<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationExpiredEvent;
use App\Message\ExpireTeamInvitationMessage;
use App\Repository\TeamInvitationRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Changes nothing: whether an invitation has expired is read from its date.
 * One that was answered or revoked, or is gone, ends quietly. No lock: an
 * expired invitation cannot be answered any more.
 */
#[AsMessageHandler]
final readonly class ExpireTeamInvitationMessageHandler
{
    public function __construct(
        private TeamInvitationRepository $invitationRepository,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ExpireTeamInvitationMessage $message): void
    {
        $invitation = $this->invitationRepository->find($message->invitationId);
        if ($invitation === null || $invitation->status !== InvitationStatusEnum::PENDING || !$invitation->isExpired()) {
            $this->logger->info('Invitation {invitationId} did not expire unanswered; nothing to tell', [
                'invitationId' => $message->invitationId,
                'status' => $invitation?->status->value,
            ]);

            return;
        }

        $this->eventDispatcher->dispatch(new TeamInvitationExpiredEvent($invitation));
    }
}
