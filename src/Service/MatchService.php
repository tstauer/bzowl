<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Dto\ParticipantViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Repository\MatchRepository;

final readonly class MatchService
{
    public function __construct(
        private MatchRanking $matchRanking,
        private MatchRepository $repository,
    ) {
    }

    public function getViewData(MatchEntity $matchEntity): MatchViewData
    {
        $resultEntities = $matchEntity->results->toArray();
        $scores = array_map(static fn(MatchResultEntity $result): int => $result->score, $resultEntities);

        // Standing, draw state and winners share one rule set with the ELO ratings
        // via MatchRanking / MatchOutcomeEnum, so the two cannot drift apart.
        $ranks = $this->matchRanking->ranks($scores);
        $isDraw = $this->matchRanking->isDraw($scores);
        $winnerIndexes = $this->matchRanking->winnerIndexes($scores);

        $matchResults = [];
        $winners = [];
        foreach ($resultEntities as $index => $matchResultEntity) {
            $participants = [];
            foreach ($matchResultEntity->getParticipants() as $participant) {
                $participants[] = new ParticipantViewData($participant->id, (string)$participant->username);
            }

            $isWinner = in_array($index, $winnerIndexes, true);
            $matchResult = new MatchResultViewData(
                $matchResultEntity->team->id,
                $matchResultEntity->team->name,
                $matchResultEntity->score,
                $matchResultEntity->teamColor,
                $participants,
                $ranks[$index],
                $isWinner,
                $matchResultEntity->oldRating,
                $matchResultEntity->newRating,
            );
            $matchResults[] = $matchResult;
            if ($isWinner) {
                $winners[] = $matchResult;
            }
        }

        $editor = $matchEntity->getLastModifiedBy();

        return new MatchViewData(
            $matchEntity->id,
            $matchEntity->timestamp,
            $matchEntity->duration,
            $matchResults,
            $winners,
            $isDraw,
            $editor !== null ? new ParticipantViewData($editor->id, (string) $editor->username) : null,
            $matchEntity->getLastModifiedAt(),
            $matchEntity->type,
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

    // Rating application and chain replay live in MatchRatingService: this
    // service assembles view data, that one owns the write-side rating rules.
}
