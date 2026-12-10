<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * What the app recorded when a team was deactivated, for its page: "Deactivated
 * on 3 Aug, by Łukasz.W, its captain then" and "deactivating removed all 5".
 * Teams deactivated before 2026-12-10 have no record.
 */
final readonly class TeamDeactivationRecordViewData
{
    public function __construct(
        public DateTimeImmutable $at,
        public ?int $byId,
        public ?string $byName,
        public bool $byCaptain,
        public int $memberCount,
    ) {
    }
}
