<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Dto\PaginationViewData;
use App\Dto\ParticipantViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Repository\MatchRepository;

final readonly class MatchService
{
    /** Matches per page on the match list — a league holds thousands of matches. */
    public const int LIST_PAGE_SIZE = 50;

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

    /**
     * One page of the match list, newest first, or null when the page does not
     * exist (the controller answers 404).
     *
     * @return array{matches: list<MatchViewData>, pagination: PaginationViewData}|null
     */
    public function getListPage(int $page): ?array
    {
        $pagination = new PaginationViewData($page, self::LIST_PAGE_SIZE, $this->repository->countListed());
        if ($pagination->isOutOfRange()) {
            return null;
        }

        return [
            'matches' => array_map(
                fn(MatchEntity $match) => $this->getViewData($match),
                $this->repository->findListPage($pagination->perPage, $pagination->offset()),
            ),
            'pagination' => $pagination,
        ];
    }

    // Rating application and chain replay live in MatchRatingService: this
    // service assembles view data, that one owns the write-side rating rules.
}
