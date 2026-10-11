<?php

declare(strict_types=1);

namespace App\Event;

use App\Dto\MatchApi\ReportData;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;

/**
 * A game server reported a match that is too old to be stored.
 *
 * Nothing of the match is in the database, so the event carries what a
 * listener needs to tell the teams about it.
 */
final readonly class MatchReportRejectedEvent
{
    /**
     * @param array<int, TeamEntity> $teams      team id => team, for every side of the report
     * @param UserEntity             $reportedBy the user who would have entered the match
     */
    public function __construct(
        public ReportData $report,
        public ServerEntity $server,
        public array $teams,
        public UserEntity $reportedBy,
        public DateTimeImmutable $receivedAt,
    ) {
    }
}
