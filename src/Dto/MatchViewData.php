<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\MatchTypeEnum;
use DateInterval;
use DateTimeImmutable;

final readonly class MatchViewData
{
    /** A match entered more than this many days after it ended counts as entered late. */
    public const int LATE_ENTRY_DAYS = 7;

    /**
     * @param list<MatchResultViewData> $matchResults in the order they were recorded
     * @param ParticipantViewData $createdBy who entered the match; never changes
     * @param DateTimeImmutable $createdAt when the match was entered; never changes
     * @param list<MatchResultViewData> $winners every rank-1 result; empty when the match is a draw
     * @param bool $isDraw true when two or more teams all share the same score
     * @param ParticipantViewData|null $lastModifiedBy who last changed the match after it was entered; null when nobody did
     * @param DateTimeImmutable|null $lastModifiedAt when that happened; null when nobody did
     * @param MatchTypeEnum $type what the match counts for; fun matches are unrated
     * @param string|null $map the map it was played on; null when unknown, or when the page does not name it
     */
    public function __construct(
        public int $id,
        public DateTimeImmutable $timestamp,
        public DateInterval $duration,
        public array $matchResults,
        public ParticipantViewData $createdBy,
        public DateTimeImmutable $createdAt,
        public array $winners = [],
        public bool $isDraw = false,
        public ?ParticipantViewData $lastModifiedBy = null,
        public ?DateTimeImmutable $lastModifiedAt = null,
        public MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
        public ?string $map = null,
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

    /** Whether a side has no league team, only a color: no team rating, no season standings. */
    public function hasSideWithoutTeam(): bool
    {
        return array_any($this->matchResults, static fn(MatchResultViewData $side): bool => $side->teamId === null);
    }

    /**
     * Whether the match moved ratings, but only those of its players: a team
     * against a color. Read from the stored ratings, so it says what happened.
     */
    public function hasOnlyPlayersRated(): bool
    {
        return $this->isRated() && $this->hasSideWithoutTeam() && array_any(
            $this->matchResults,
            static fn(MatchResultViewData $side): bool => array_any($side->participants, static fn(ParticipantViewData $player): bool => $player->ratingChange() !== null),
        );
    }

    /**
     * Full days between the end of the match and its entry, when that is
     * more than LATE_ENTRY_DAYS; null for a match entered in time.
     */
    public function daysEnteredLate(): ?int
    {
        return self::lateDays($this->timestamp, $this->duration, $this->createdAt);
    }

    /**
     * The same rule for any match, so the match list and the team page agree:
     * full days from the end of the match to its entry, when more than
     * LATE_ENTRY_DAYS; null otherwise.
     */
    public static function lateDays(DateTimeImmutable $timestamp, DateInterval $duration, DateTimeImmutable $createdAt): ?int
    {
        $end = $timestamp->add($duration);
        $days = intdiv($createdAt->getTimestamp() - $end->getTimestamp(), 86400);

        return $days > self::LATE_ENTRY_DAYS ? $days : null;
    }
}
