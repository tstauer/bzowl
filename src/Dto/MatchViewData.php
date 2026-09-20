<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\MatchTypeEnum;
use DateInterval;
use DateTimeImmutable;

final readonly class MatchViewData
{
    /**
     * @param list<MatchResultViewData> $matchResults in the order they were recorded
     * @param list<MatchResultViewData> $winners every rank-1 result; empty when the match is a draw
     * @param bool $isDraw true when two or more teams all share the same score
     * @param ParticipantViewData|null $lastModifiedBy who entered or last edited the match; null for legacy/API matches
     * @param DateTimeImmutable|null $lastModifiedAt when that happened; null for legacy/API matches
     * @param MatchTypeEnum $type what the match counts for; fun matches are unrated
     */
    public function __construct(
        public int $id,
        public DateTimeImmutable $timestamp,
        public DateInterval $duration,
        public array $matchResults,
        public array $winners = [],
        public bool $isDraw = false,
        public ?ParticipantViewData $lastModifiedBy = null,
        public ?DateTimeImmutable $lastModifiedAt = null,
        public MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
    ) {
    }

    /**
     * Whether the match feeds the ELO team rating (delegated to the enum, so
     * templates stay agnostic of the underlying values).
     */
    public function isRated(): bool
    {
        return $this->type->isRated();
    }
}
