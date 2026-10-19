<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\TeamMatchRowViewData;
use App\Dto\TeamRecordViewData;
use App\Dto\YourTeamViewData;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;

/**
 * The form of one team for the home page's "Your team": its rating and
 * place, its record, the rating line, and the last matches it played. One
 * query for the team's history, one for the league's current ratings.
 *
 * The record counts only official matches between exactly two teams, the
 * ones that move the rating (MatchRatingService); the outcome follows
 * MatchRanking, like everywhere else.
 */
final readonly class TeamFormService
{
    /** Rows in "Last 3 matches played". */
    public const int LAST_MATCHES = 3;

    public function __construct(
        private MatchResultRepository $matchResultRepository,
        private TeamRepository $teamRepository,
        private EloCalculator $eloCalculator,
        private RatingLineBuilder $ratingLineBuilder,
        private MatchRanking $matchRanking = new MatchRanking(),
    ) {
    }

    public function getYourTeamViewData(TeamEntity $team): YourTeamViewData
    {
        $teamId = (int) $team->id;
        $history = $this->matchResultRepository->findTeamHistory($teamId);
        $startRating = $this->eloCalculator->getDefaultRating();

        $won = $drawn = $lost = 0;
        $notCounted = [];
        $steps = [];
        foreach ($history as $result) {
            $match = $result->match;
            $teamCount = $match->results->count();

            if ($match->type === MatchTypeEnum::OFFICIAL && $teamCount === 2) {
                match ($this->outcome($result)) {
                    TeamMatchRowViewData::OUTCOME_WON => $won++,
                    TeamMatchRowViewData::OUTCOME_DRAWN => $drawn++,
                    default => $lost++,
                };
            } else {
                $notCounted[] = [
                    'matchId' => (int) $match->id,
                    'date' => $match->timestamp,
                    'teamCount' => $teamCount,
                    'fun' => !$match->type->isRated(),
                ];
            }

            if ($match->type->isRated() && $result->newRating !== null) {
                $steps[] = ['date' => $match->timestamp, 'rating' => $result->newRating];
            }
        }

        $rating = $steps === [] ? $startRating : $steps[array_key_last($steps)]['rating'];
        [$rank, $rankedTeams] = $this->rank($teamId, $rating, $startRating);

        $notCounted = array_reverse($notCounted);
        $record = new TeamRecordViewData(
            $won,
            $drawn,
            $lost,
            array_slice($notCounted, 0, TeamRecordViewData::NOT_COUNTED_SHOWN),
            count($notCounted),
        );

        // A line needs two steps at least: one rated match is a sentence.
        $hasLine = count($steps) >= 2;

        return new YourTeamViewData(
            teamId: $teamId,
            teamName: $team->name,
            rating: $rating,
            startRating: $startRating,
            rank: $rank,
            rankedTeams: $rankedTeams,
            record: $record,
            ratedMatches: count($steps),
            ratingLine: $hasLine
                ? $this->ratingLineBuilder->build($startRating, $steps, RatingLineBuilder::WIDE['width'], RatingLineBuilder::WIDE['height'])
                : null,
            ratingLineNarrow: $hasLine
                ? $this->ratingLineBuilder->build($startRating, $steps, RatingLineBuilder::NARROW['width'], RatingLineBuilder::NARROW['height'])
                : null,
            lastMatches: array_map(
                $this->toRow(...),
                array_reverse(array_slice($history, -self::LAST_MATCHES)),
            ),
            totalMatches: count($history),
        );
    }

    /**
     * The team's place among all active teams by current rating (shared
     * ratings share a place), and the number of active teams. Teams without
     * a rated match stand at the start rating, like on the team list.
     *
     * @return array{int, int}
     */
    private function rank(int $teamId, int $rating, int $startRating): array
    {
        $ratings = $this->matchResultRepository->findLatestRatingsPerTeam();
        $teams = $this->teamRepository->findAllActive();

        $higher = 0;
        $ranked = 0;
        $isActive = false;
        foreach ($teams as $other) {
            $ranked++;
            if ($other->id === $teamId) {
                $isActive = true;
                continue;
            }
            if (($ratings[$other->id] ?? $startRating) > $rating) {
                $higher++;
            }
        }

        // A deactivated team still sees where it would stand.
        return [$higher + 1, $isActive ? $ranked : $ranked + 1];
    }

    private function toRow(MatchResultEntity $result): TeamMatchRowViewData
    {
        $match = $result->match;
        $results = array_values($match->results->toArray());
        $teamCount = count($results);
        $scores = array_map(static fn (MatchResultEntity $other): int => $other->score, $results);
        $ownIndex = (int) array_search($result, $results, true);

        $opponents = [];
        foreach ($results as $other) {
            if ($other !== $result) {
                $opponents[] = ['id' => (int) $other->team?->id, 'name' => (string) $other->team?->name];
            }
        }

        $rated = $match->type->isRated() && $result->newRating !== null;

        return new TeamMatchRowViewData(
            matchId: (int) $match->id,
            timestamp: $match->timestamp,
            outcome: $this->outcome($result),
            place: $this->matchRanking->ranks($scores)[$ownIndex],
            teamCount: $teamCount,
            ownScore: $result->score,
            otherScore: $teamCount === 2 ? $results[1 - $ownIndex]->score : null,
            opponents: $opponents,
            fun: !$match->type->isRated(),
            change: $rated && $result->oldRating !== null ? $result->newRating - $result->oldRating : null,
            ratingAfter: $rated ? $result->newRating : null,
        );
    }

    /** Won, drawn, or lost for two teams; the place for more; nothing alone. */
    private function outcome(MatchResultEntity $result): string
    {
        $results = array_values($result->match->results->toArray());
        $teamCount = count($results);
        if ($teamCount < 2) {
            return TeamMatchRowViewData::OUTCOME_SINGLE;
        }
        if ($teamCount > 2) {
            return TeamMatchRowViewData::OUTCOME_PLACE;
        }

        $scores = array_map(static fn (MatchResultEntity $other): int => $other->score, $results);
        if ($this->matchRanking->isDraw($scores)) {
            return TeamMatchRowViewData::OUTCOME_DRAWN;
        }

        $ownIndex = array_search($result, $results, true);

        return in_array($ownIndex, $this->matchRanking->winnerIndexes($scores), true)
            ? TeamMatchRowViewData::OUTCOME_WON
            : TeamMatchRowViewData::OUTCOME_LOST;
    }
}
