<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * One row of "Record against each opponent" on the team page: won, drawn,
 * and lost against one team, over the same matches as the statistics
 * (official, exactly two teams), the rating change they brought, and the
 * last of them.
 */
final readonly class TeamOpponentRecordViewData
{
    /**
     * @param int $change the sum of the rating changes in these matches
     * @param TeamMatchRowViewData|null $last the most recently played of them; null only for the totals row
     */
    public function __construct(
        public int $teamId,
        public string $name,
        public int $won,
        public int $drawn,
        public int $lost,
        public int $change,
        public ?TeamMatchRowViewData $last,
    ) {
    }

    public function matches(): int
    {
        return $this->won + $this->drawn + $this->lost;
    }
}
