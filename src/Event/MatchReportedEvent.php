<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\MatchEntity;
use App\Entity\MatchReportEntity;

/**
 * A game server reported a match, and the match is stored.
 */
final readonly class MatchReportedEvent
{
    public function __construct(
        public MatchEntity $match,
        public MatchReportEntity $receipt,
    ) {
    }
}
