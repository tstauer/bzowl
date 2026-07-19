<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Dto\ParticipantViewData;
use App\Entity\MatchEntity;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use DateTimeImmutable;

final readonly class MatchService
{
    public function __construct(
        private EloCalculator $eloCalculator,
        private MatchRepository $repository,
        private MatchResultRepository $matchResultRepository,
    ) {
    }

    public function getViewData(MatchEntity $matchEntity): MatchViewData
    {
        $matchResults = [];
        foreach ($matchEntity->results as $matchResultEntity) {
            $participants = [];
            foreach ($matchResultEntity->participants as $participant) {
                $participants[] = new ParticipantViewData($participant->id, (string)$participant->username);
            }

            $matchResults[] = new MatchResultViewData(
                $matchResultEntity->team->id,
                $matchResultEntity->team->name,
                $matchResultEntity->score,
                $matchResultEntity->teamColor,
                $participants,
            );
        }

        return new MatchViewData(
            $matchEntity->id,
            $matchEntity->timestamp,
            $matchEntity->duration,
            $matchResults
        );
    }

    public function getListViewData(): array
    {
        $matchResults = $this->repository->getMatches(50, 0);

        return array_map(
            fn(MatchEntity $match) => $this->getViewData($match),
            $matchResults
        );
    }

    /**
     * Apply ELO ratings to match results
     * Calculates ratings based on the match outcome and applies them to the teams
     */
    public function applyRatings(MatchEntity $match): void
    {
        $results = $match->results->toArray();
        if (count($results) !== 2) {
            return; // ELO only works with exactly 2 teams
        }

        [$resultA, $resultB] = $results;

        // Get current ratings from the most recent matches before this timestamp
        $ratingA = $this->getRatingAtTime($resultA->team->id, $match->timestamp);
        $ratingB = $this->getRatingAtTime($resultB->team->id, $match->timestamp);

        // Calculate new ratings using ELO algorithm
        $calculated = $this->eloCalculator->calculateNewRatings(
            $ratingA,
            $ratingB,
            $resultA->score,
            $resultB->score,
            $match->duration
        );

        // Apply ratings to results
        $resultA->oldRating = $ratingA;
        $resultA->newRating = $calculated['ratingA'];
        $resultB->oldRating = $ratingB;
        $resultB->newRating = $calculated['ratingB'];
    }

    /**
     * Get a team's rating at a specific point in time
     * Returns the newRating from their most recent match before the given timestamp
     * Returns default rating (1200) if no previous matches found
     */
    private function getRatingAtTime(int $teamId, DateTimeImmutable $timestamp): int
    {
        $result = $this->matchResultRepository->createQueryBuilder('mr')
            ->join('mr.match', 'm')
            ->where('m.timestamp < :timestamp')
            ->andWhere('mr.team = :teamId')
            ->setParameter('timestamp', $timestamp)
            ->setParameter('teamId', $teamId)
            ->orderBy('m.timestamp', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result?->newRating ?? $this->eloCalculator->getDefaultRating();
    }
}
