<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

use App\Entity\MatchEntity;

/**
 * What became of a match report.
 */
final readonly class MatchReportResult
{
    /**
     * @param bool                        $duplicate true when this report was stored before and nothing changed now
     * @param list<array<string, string>> $warnings  things the website left out, e.g. a player without account
     */
    public function __construct(
        public MatchEntity $match,
        public bool $duplicate,
        public array $warnings = [],
    ) {
    }
}
