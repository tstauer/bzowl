<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use DateTimeImmutable;

/**
 * Applies ELO ratings to matches and keeps the rating chain consistent.
 *
 * A team's rating is derived from the chain of its official matches, so editing
 * or deleting a match in the middle of the history invalidates every later
 * rating — including those of teams that never faced the edited match directly
 * (A beats B, B plays C afterwards: C's match depends on B's updated rating).
 * Instead of tracking that graph, every write replays the whole chain from the
 * earliest affected timestamp onward: chronological, deterministic, and cheap
 * at league scale (product decision 2026-09).
 *
 * Fun matches are consequence-free: they carry null ratings and are skipped by
 * the replay. So are official matches of more or fewer than two sides. A side
 * without a league team has no team rating: a team that plays "Red" keeps its
 * rating, and only the players are rated. The EloCalculator stays pure — the
 * decision WHETHER to rate a match lives here, the math lives there.
 *
 * Player ratings ride the same replay pass: each recorded participant is rated
 * individually against the opposing side's average player rating, seeded and
 * propagated exactly like the team ratings. Player rating is best effort — a
 * match without recorded participants on both sides simply has no player
 * baseline and is skipped for players.
 */
final readonly class MatchRatingService
{
    public function __construct(
        private EloCalculator $eloCalculator,
        private MatchRepository $matchRepository,
        private MatchResultRepository $matchResultRepository,
        private MatchParticipationRepository $matchParticipationRepository,
    ) {
    }

    /**
     * Rate a new or edited match, then replay every later match it can affect.
     *
     * Pass $previousTimestamp when an edit may have moved the match: forms
     * mutate the entity in place, so the caller snapshots the original value
     * before handling the request. The replay starts at the earlier of the two.
     * Nothing is flushed here; the caller persists in a single transaction.
     */
    public function applyRatings(MatchEntity $match, ?DateTimeImmutable $previousTimestamp = null): void
    {
        $from = $match->timestamp;
        if ($previousTimestamp !== null && $previousTimestamp < $from) {
            $from = $previousTimestamp;
        }

        // The window may contain the edited match's stale database image (same
        // identity-map instance); the in-memory state is authoritative. A new
        // match (id null) is not persisted yet and simply joins the window.
        $window = array_filter(
            $this->matchRepository->findPlayedFrom($from),
            static fn(MatchEntity $other): bool => $other->id === null || $other->id !== $match->id,
        );
        $window[] = $match;

        $this->rateWindow($from, $window);
    }

    /**
     * Whether the match moves any rating: official, two sides, and somebody to
     * rate. That is two league teams, or players on both sides when a side has
     * no team. The replay below and the notice after a deletion both ask this.
     */
    public static function rates(MatchEntity $match): bool
    {
        if (!$match->type->isRated() || $match->results->count() !== 2) {
            return false;
        }

        return self::ratesTeams($match)
            || !$match->results->exists(static fn(int $key, MatchResultEntity $side): bool => $side->participations->isEmpty());
    }

    /**
     * Whether the match moves the ratings of its teams: official, between
     * exactly two league teams.
     */
    public static function ratesTeams(MatchEntity $match): bool
    {
        return $match->type->isRated()
            && $match->results->count() === 2
            && !$match->results->exists(static fn(int $key, MatchResultEntity $side): bool => $side->team === null);
    }

    /**
     * Recompute ratings for every match played at or after a point in time.
     * Standalone entry point for deletions, where the match is already gone.
     * Nothing is flushed here; the caller persists in a single transaction.
     */
    public function replayFrom(DateTimeImmutable $from): void
    {
        $this->rateWindow($from, $this->matchRepository->findPlayedFrom($from));
    }

    /**
     * @param list<MatchEntity> $matches
     */
    private function rateWindow(DateTimeImmutable $from, array $matches): void
    {
        // Chronological; equal kickoff times fall back to recording order, and a
        // not-yet-persisted match (id null) counts as recorded last. This mirrors
        // the id tie-break in MatchResultRepository::findLatestRatingForTeam().
        usort(
            $matches,
            static fn(MatchEntity $a, MatchEntity $b): int => [$a->timestamp, $a->id ?? PHP_INT_MAX] <=> [$b->timestamp, $b->id ?? PHP_INT_MAX],
        );

        /** @var array<int, int> $ratings team id => current rating within the replay */
        $ratings = [];
        /** @var array<int, int> $playerRatings user id => current player rating within the replay */
        $playerRatings = [];

        foreach ($matches as $match) {
            // A removed result leaves a gap in the keys (1, 2 after removing 0).
            $results = array_values($match->results->toArray());

            if (!self::rates($match)) {
                // Clear leftovers: a fun match, or one that has more or fewer
                // than two sides now, carries no ratings, and a later replay
                // must not start a team or a player from them.
                foreach ($results as $result) {
                    $result->oldRating = null;
                    $result->newRating = null;
                    foreach ($result->participations as $participation) {
                        $participation->oldRating = null;
                        $participation->newRating = null;
                    }
                }
                continue;
            }

            [$resultA, $resultB] = $results;
            $this->rateTeams($match, $resultA, $resultB, $ratings, $from);
            $this->rateParticipations($match, $resultA, $resultB, $playerRatings, $from);
        }
    }

    /**
     * Rates two league teams against each other. Without a team on both sides
     * there is no opponent rating: ratings from before an edit are cleared, so
     * a later replay cannot start a team from them.
     *
     * @param array<int, int> $ratings
     */
    private function rateTeams(
        MatchEntity $match,
        MatchResultEntity $resultA,
        MatchResultEntity $resultB,
        array &$ratings,
        DateTimeImmutable $from,
    ): void {
        if (!self::ratesTeams($match)) {
            foreach ([$resultA, $resultB] as $result) {
                $result->oldRating = null;
                $result->newRating = null;
            }

            return;
        }

        $ratingA = $this->currentRating($ratings, $resultA->team->id, $from);
        $ratingB = $this->currentRating($ratings, $resultB->team->id, $from);

        $calculated = $this->eloCalculator->calculateNewRatings(
            $ratingA,
            $ratingB,
            $resultA->score,
            $resultB->score,
            $match->duration,
        );

        $resultA->oldRating = $ratingA;
        $resultA->newRating = $calculated['ratingA'];
        $resultB->oldRating = $ratingB;
        $resultB->newRating = $calculated['ratingB'];

        $ratings[(int) $resultA->team->id] = $calculated['ratingA'];
        $ratings[(int) $resultB->team->id] = $calculated['ratingB'];
    }

    /**
     * Rates every recorded participant of both sides: each player against the
     * opposing side's average player rating, using the same ELO rule set as
     * the teams (EloCalculator::calculatePlayerRatingChange).
     *
     * Best effort: without recorded participants on BOTH sides there is no
     * opponent baseline, so the match stays unrated for players — stale
     * ratings from an earlier edit are cleared, mirroring the fun-match rule.
     *
     * @param array<int, int> $playerRatings
     */
    private function rateParticipations(
        MatchEntity $match,
        MatchResultEntity $resultA,
        MatchResultEntity $resultB,
        array &$playerRatings,
        DateTimeImmutable $from,
    ): void {
        $sides = [
            [$resultA, $resultB, $resultA->participations->toArray()],
            [$resultB, $resultA, $resultB->participations->toArray()],
        ];

        if ($sides[0][2] === [] || $sides[1][2] === []) {
            foreach ([...$sides[0][2], ...$sides[1][2]] as $participation) {
                $participation->oldRating = null;
                $participation->newRating = null;
            }

            return;
        }

        // Seed every participant before computing anything: both sides must
        // enter the match with their pre-match ratings, never with the
        // intermediate updates this match itself produces.
        /** @var array<int, int> $entering participation object id => rating entering the match */
        $entering = [];
        foreach ($sides as [, , $participations]) {
            foreach ($participations as $participation) {
                $entering[spl_object_id($participation)] = $this->currentPlayerRating($playerRatings, $participation->user->id, $from);
            }
        }

        foreach ($sides as $sideIndex => [$own, $opponent, $participations]) {
            $opponentAverage = array_sum(array_map(
                static fn(MatchParticipationEntity $p): int => $entering[spl_object_id($p)],
                $sides[1 - $sideIndex][2],
            )) / count($sides[1 - $sideIndex][2]);

            foreach ($participations as $participation) {
                $old = $entering[spl_object_id($participation)];
                $change = $this->eloCalculator->calculatePlayerRatingChange(
                    $old,
                    $opponentAverage,
                    $own->score,
                    $opponent->score,
                    $match->duration,
                );

                $participation->oldRating = $old;
                $participation->newRating = $old + $change;
                $playerRatings[(int) $participation->user->id] = $participation->newRating;
            }
        }
    }

    /**
     * A player's rating entering the window: their rating after the last rated
     * participation before the replay start, or the default rating.
     *
     * @param array<int, int> $playerRatings
     */
    private function currentPlayerRating(array &$playerRatings, int $userId, DateTimeImmutable $from): int
    {
        return $playerRatings[$userId] ??= $this->matchParticipationRepository->findLatestRatingForUser($userId, $from)
            ?? $this->eloCalculator->getDefaultRating();
    }

    /**
     * A team's rating entering the window: its rating after the last official
     * match before the replay start, or the default rating for new teams.
     *
     * @param array<int, int> $ratings
     */
    private function currentRating(array &$ratings, int $teamId, DateTimeImmutable $from): int
    {
        return $ratings[$teamId] ??= $this->matchResultRepository->findLatestRatingForTeam($teamId, $from)
            ?? $this->eloCalculator->getDefaultRating();
    }
}
