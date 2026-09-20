<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MatchEntity;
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
 * the replay. The EloCalculator stays pure — the decision WHETHER to rate a
 * match lives here, the math lives there.
 */
final readonly class MatchRatingService
{
    public function __construct(
        private EloCalculator $eloCalculator,
        private MatchRepository $matchRepository,
        private MatchResultRepository $matchResultRepository,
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

        foreach ($matches as $match) {
            $results = $match->results->toArray();

            if (!$match->type->isRated()) {
                // Clear leftovers from a type change: unrated matches carry no ratings.
                foreach ($results as $result) {
                    $result->oldRating = null;
                    $result->newRating = null;
                }
                continue;
            }

            if (count($results) !== 2) {
                continue; // ELO only works with exactly 2 teams
            }

            [$resultA, $resultB] = $results;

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

            $ratings[$resultA->team->id] = $calculated['ratingA'];
            $ratings[$resultB->team->id] = $calculated['ratingB'];
        }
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
