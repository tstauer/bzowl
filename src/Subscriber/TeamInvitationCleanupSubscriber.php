<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Event\TeamDeactivatedEvent;
use App\Repository\TeamInvitationRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * A deactivated team takes back its open invitations, so nobody can join a
 * team that no longer plays. If this fails, accepting is still refused
 * (AcceptTeamInvitationMessageHandler), and the invitations expire anyway.
 */
final readonly class TeamInvitationCleanupSubscriber
{
    public function __construct(
        private TeamInvitationRepository $invitationRepository,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function onTeamDeactivated(TeamDeactivatedEvent $event): void
    {
        $deleted = $this->invitationRepository->deletePendingInvitationsForTeam($event->team);

        $this->logger->info('Deleted {count} open invitations of deactivated team {teamName}', [
            'count' => $deleted,
            'teamName' => $event->team->name,
            'teamId' => $event->team->id,
        ]);
    }
}
