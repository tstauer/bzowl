<?php

declare(strict_types=1);

namespace App\Dto;

use DateTimeImmutable;

/**
 * Won, drawn, and lost of one team, counted over official matches between
 * exactly two teams: the ones that move the rating. Everything else is
 * listed as not counted, so the numbers explain themselves.
 */
final readonly class TeamRecordViewData
{
    /** The longest "Not counted" list shown; older ones only count in $notCountedTotal. */
    public const int NOT_COUNTED_SHOWN = 3;

    /**
     * @param list<array{matchId: int, date: DateTimeImmutable, teamCount: int, fun: bool}> $notCounted newest played first, at most NOT_COUNTED_SHOWN
     */
    public function __construct(
        public int $won,
        public int $drawn,
        public int $lost,
        public array $notCounted,
        public int $notCountedTotal,
    ) {
    }

    /** Official two-team matches: won + drawn + lost. */
    public function counted(): int
    {
        return $this->won + $this->drawn + $this->lost;
    }
}
