<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ListPageViewData;
use App\Dto\MatchSearch;
use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Dto\ParticipantViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Repository\MatchRepository;
use App\Repository\TeamRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class MatchService
{
    /** Matches per page on the match list — a league holds thousands of matches. */
    public const int LIST_PAGE_SIZE = 50;

    /** How many other matches of its teams a match page lists below it. */
    public const int OTHER_MATCHES = 10;

    public function __construct(
        private MatchRanking $matchRanking,
        private MatchRepository $repository,
        private ListPaginator $listPaginator,
        private MatchRatingService $matchRatingService,
        private EntityManagerInterface $entityManager,
        private TeamRepository $teamRepository,
    ) {
    }

    /**
     * Stores and rates a match from the new-match form.
     *
     * @return MatchEntity the match as stored: for the same form sent again (the same
     *                     user and one-time key), the one stored the first time, rated once
     */
    public function enter(MatchEntity $match): MatchEntity
    {
        $stored = $this->findEnteredBefore($match);
        if ($stored !== null) {
            return $stored;
        }

        // Rates the match and replays every later match it can affect
        // (a backfilled timestamp reaches into the middle of the chain).
        $this->matchRatingService->applyRatings($match);

        $this->entityManager->persist($match);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Sent twice at the same moment: the database let the other request store it.
            // The entity manager is closed now, so only read.
            return $this->findEnteredBefore($match) ?? throw $exception;
        }

        return $match;
    }

    /**
     * The match the same form stored before. Without a key there is no repeat:
     * looking for "no key" would find any older match of that user.
     */
    private function findEnteredBefore(MatchEntity $match): ?MatchEntity
    {
        if ($match->submissionKey === null) {
            return null;
        }

        return $this->repository->findOneBy(['createdBy' => $match->createdBy, 'submissionKey' => $match->submissionKey]);
    }

    public function getViewData(MatchEntity $matchEntity, ?string $map = null): MatchViewData
    {
        $resultEntities = $matchEntity->results->toArray();
        $scores = array_map(static fn(MatchResultEntity $result): int => $result->score, $resultEntities);

        // Standing, draw state, and winners share one rule set with the ELO ratings
        // via MatchRanking / MatchOutcomeEnum, so the two cannot drift apart.
        $ranks = $this->matchRanking->ranks($scores);
        $isDraw = $this->matchRanking->isDraw($scores);
        $winnerIndexes = $this->matchRanking->winnerIndexes($scores);

        $matchResults = [];
        $winners = [];
        foreach ($resultEntities as $index => $matchResultEntity) {
            $participants = [];
            foreach ($matchResultEntity->participations as $participation) {
                if ($participation->user === null) {
                    continue;
                }
                $participants[] = new ParticipantViewData(
                    $participation->user->id,
                    (string) $participation->user->username,
                    $participation->oldRating,
                    $participation->newRating,
                );
            }

            $isWinner = in_array($index, $winnerIndexes, true);
            $matchResult = new MatchResultViewData(
                $matchResultEntity->team?->id,
                $matchResultEntity->sideName(),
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
            new ParticipantViewData($matchEntity->createdBy->id, (string) $matchEntity->createdBy->username),
            $matchEntity->createdAt,
            $winners,
            $isDraw,
            $editor !== null ? new ParticipantViewData($editor->id, (string) $editor->username) : null,
            $matchEntity->getLastModifiedAt(),
            $matchEntity->type,
            $map,
        );
    }

    /**
     * One page of the match list, newest first, or null when the page does not
     * exist (the controller answers 404). A search narrows it: the teams whose
     * names hold its texts are picked here, where case and accents can be
     * ignored on every database. $maps knows the names of the map asked for.
     *
     * @return ListPageViewData<MatchViewData>|null
     */
    public function getListPage(int $page, MatchSearch $search = new MatchSearch(), DateTimeImmutable $now = new DateTimeImmutable(), ?PlayedMaps $maps = null): ?ListPageViewData
    {
        $query = $this->repository->createListQueryBuilder();
        if ($search->isActive()) {
            $names = $this->teamRepository->findNames();
            $ids = static fn(callable $fits): array => array_keys(array_filter($names, $fits));
            $query = $this->repository->createSearchQueryBuilder(
                $search->team === '' ? null : $ids($search->teamMatches(...)),
                $search->against === '' ? null : $ids($search->againstMatches(...)),
                $search->map === '' ? null : $maps?->reportedAs($search->map) ?? [$search->map],
                ...$search->period($now),
            );
        }

        return $this->listPaginator
            ->paginate($query, $page, self::LIST_PAGE_SIZE, fetchJoinCollection: true)
            ?->map(fn(MatchEntity $match) => $this->getViewData($match));
    }

    /**
     * The years the search offers, newest first.
     *
     * @return list<int>
     */
    public function getYears(): array
    {
        return $this->repository->findYears();
    }

    /**
     * Below a match: the newest other matches in which at least two of its
     * teams played (MatchRepository::findOtherMatchesBetween()).
     *
     * @return list<MatchViewData>
     */
    public function getOtherMatchesBetween(MatchEntity $match): array
    {
        return array_map(
            fn (MatchEntity $other): MatchViewData => $this->getViewData($other),
            $this->repository->findOtherMatchesBetween($match, self::OTHER_MATCHES),
        );
    }

    // Rating application and chain replay live in MatchRatingService: this
    // service assembles view data, that one owns the write-side rating rules.
}
