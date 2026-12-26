<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchViewData;
use App\Dto\PaginationViewData;
use App\Dto\ParticipantViewData;
use App\Dto\PlayerFormViewData;
use App\Dto\PlayerPageViewData;
use App\Dto\TeamMatchRowViewData;
use App\Dto\TeamOpponentRecordViewData;
use App\Dto\TeamPageViewData;
use App\Dto\TeamRecordViewData;
use App\Dto\YourTeamViewData;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\LedgerRowsEnum;
use App\Enum\TeamMatchSortEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use DateTimeImmutable;

/**
 * The form of one team: its rating and place, its record, the rating line,
 * and its matches. The home page's "Your team" shows the last three; the
 * team page adds the match list, the ledger, and the record against each
 * opponent. One query for the team's history, one for the league's current
 * ratings. The player page shows the same parts for one player, from the
 * matches they were in the line-up of.
 *
 * A team's record counts only official matches between exactly two league
 * teams, the ones that move its rating (MatchRatingService); a player's every
 * official match of two sides, as a side without a league team moves player
 * ratings too. The outcome follows MatchRanking, like everywhere else.
 */
final readonly class TeamFormService
{
    /** Rows in "Last 3 matches played". */
    public const int LAST_MATCHES = 3;

    /** Rows per page of the match list on the team page. */
    public const int MATCHES_PER_PAGE = 10;

    public function __construct(
        private MatchResultRepository $matchResultRepository,
        private TeamRepository $teamRepository,
        private EloCalculator $eloCalculator,
        private RatingLineBuilder $ratingLineBuilder,
        private MatchParticipationRepository $participationRepository,
        private MatchRanking $matchRanking = new MatchRanking(),
        private ActivityScore $activityScore = new ActivityScore(),
    ) {
    }

    public function getYourTeamViewData(TeamEntity $team): YourTeamViewData
    {
        $history = $this->matchResultRepository->findTeamHistory((int) $team->id);

        return $this->form($team, $history, self::LAST_MATCHES);
    }

    /**
     * Everything the team page shows beyond the team itself. Null when $page
     * is past the last page of the match list, or $ledgerPage past that of the
     * ledger (an empty list has page 1).
     */
    public function getTeamPageViewData(
        TeamEntity $team,
        TeamMatchSortEnum $sort,
        int $page,
        LedgerRowsEnum $ledgerRows = LedgerRowsEnum::DEFAULT,
        int $ledgerPage = 1,
    ): ?TeamPageViewData
    {
        $history = $this->matchResultRepository->findTeamHistory((int) $team->id);

        $pagination = new PaginationViewData($page, self::MATCHES_PER_PAGE, count($history));
        $ledgerPagination = new PaginationViewData($ledgerPage, $ledgerRows->value, count($history));
        if ($pagination->isOutOfRange() || $ledgerPagination->isOutOfRange()) {
            return null;
        }

        // History comes in played order (oldest first), so the ledger and the
        // "last" match per opponent read it backwards.
        $rows = array_map(fn (MatchResultEntity $result): TeamMatchRowViewData => $this->toRow($result, true), $history);
        $ledger = array_reverse($rows);

        $listed = self::sorted($rows, $sort);

        [$opponents, $totals] = $this->opponents($history, $ledger);

        return new TeamPageViewData(
            form: $this->form($team, $history, 0),
            foundedAt: $team->created,
            lastPlayedAt: $ledger === [] ? null : $ledger[0]->timestamp,
            memberRatings: $this->memberRatings($team),
            matches: array_slice($listed, $pagination->offset(), $pagination->perPage),
            pagination: $pagination,
            sort: $sort,
            ledger: array_slice($ledger, $ledgerPagination->offset(), $ledgerPagination->perPage),
            ledgerPagination: $ledgerPagination,
            ledgerRows: $ledgerRows,
            opponents: $opponents,
            opponentTotals: $totals,
            activityDays: ActivityScore::recentDays(),
            activityMinutes: ActivityScore::BASELINE_MINUTES,
        );
    }

    /**
     * @param list<MatchResultEntity> $history the team's results in played order
     */
    private function form(TeamEntity $team, array $history, int $lastMatches): YourTeamViewData
    {
        $teamId = (int) $team->id;
        $startRating = $this->eloCalculator->getDefaultRating();

        $steps = [];
        $stepResults = [];
        foreach ($history as $result) {
            $match = $result->match;
            if ($match->type->isRated() && $result->newRating !== null) {
                $steps[] = ['date' => $match->timestamp, 'rating' => $result->newRating];
                $stepResults[] = $result;
            }
        }

        $rating = $steps === [] ? $startRating : $steps[array_key_last($steps)]['rating'];
        [$rank, $rankedTeams] = $this->rank($teamId, $rating, $startRating);

        // A line needs two steps at least: one rated match is a sentence.
        $hasLine = count($steps) >= 2;

        return new YourTeamViewData(
            teamId: $teamId,
            teamName: $team->name,
            rating: $rating,
            startRating: $startRating,
            rank: $rank,
            rankedTeams: $rankedTeams,
            record: $this->record($history, self::countsForTeam(...)),
            ratedMatches: count($steps),
            ratingLines: $hasLine ? $this->ratingLineBuilder->buildSizes($startRating, $steps) : [],
            lastMatches: $lastMatches === 0 ? [] : array_map(
                fn (MatchResultEntity $result): TeamMatchRowViewData => $this->toRow($result),
                array_reverse(array_slice($history, -$lastMatches)),
            ),
            totalMatches: count($history),
            // The line's tooltips: one per step, so the same rated matches in the same order.
            lineMatches: $hasLine ? array_map(fn (MatchResultEntity $result): TeamMatchRowViewData => $this->toRow($result), $stepResults) : [],
        );
    }

    /**
     * Won, drawn, and lost over the matches that count, and the others named.
     *
     * @param list<MatchResultEntity> $history one side's results in played order
     * @param callable(MatchResultEntity): bool $counts
     */
    private function record(array $history, callable $counts): TeamRecordViewData
    {
        $won = $drawn = $lost = 0;
        $notCounted = [];
        foreach ($history as $result) {
            if ($counts($result)) {
                match ($this->outcome($result)) {
                    TeamMatchRowViewData::OUTCOME_WON => $won++,
                    TeamMatchRowViewData::OUTCOME_DRAWN => $drawn++,
                    default => $lost++,
                };
            } else {
                $notCounted[] = [
                    'matchId' => (int) $result->match->id,
                    'date' => $result->match->timestamp,
                    'teamCount' => $result->match->results->count(),
                    'fun' => !$result->match->type->isRated(),
                    'against' => $result->match->results->count() === 2
                        ? $result->match->results->findFirst(static fn (int $key, MatchResultEntity $other): bool => $other !== $result)?->sideName()
                        : null,
                ];
            }
        }
        $notCounted = array_reverse($notCounted);

        return new TeamRecordViewData(
            $won,
            $drawn,
            $lost,
            array_slice($notCounted, 0, TeamRecordViewData::NOT_COUNTED_SHOWN),
            count($notCounted),
        );
    }

    /**
     * The record against each opponent over the matches the statistics count,
     * and the sums over all of them. Most matches first, then by name, so the
     * regular opponents lead.
     *
     * @param list<MatchResultEntity> $history played order
     * @param list<TeamMatchRowViewData> $ledger the same matches as rows, most recently played first
     *
     * @return array{list<TeamOpponentRecordViewData>, TeamOpponentRecordViewData}
     */
    private function opponents(array $history, array $ledger): array
    {
        $counted = [];
        foreach ($history as $result) {
            if (self::countsForTeam($result)) {
                $counted[(int) $result->match->id] = true;
            }
        }

        $byTeam = [];
        foreach ($ledger as $row) {
            if (!isset($counted[$row->matchId])) {
                continue;
            }
            $opponent = $row->opponents[0];
            $entry = $byTeam[$opponent['id']] ?? ['name' => $opponent['name'], 'won' => 0, 'drawn' => 0, 'lost' => 0, 'change' => 0, 'last' => $row];
            match ($row->outcome) {
                TeamMatchRowViewData::OUTCOME_WON => $entry['won']++,
                TeamMatchRowViewData::OUTCOME_DRAWN => $entry['drawn']++,
                default => $entry['lost']++,
            };
            $entry['change'] += $row->change ?? 0;
            $byTeam[$opponent['id']] = $entry;
        }

        $records = [];
        foreach ($byTeam as $teamId => $entry) {
            $records[] = new TeamOpponentRecordViewData($teamId, $entry['name'], $entry['won'], $entry['drawn'], $entry['lost'], $entry['change'], $entry['last']);
        }
        usort($records, static fn (TeamOpponentRecordViewData $a, TeamOpponentRecordViewData $b): int => [$b->matches(), mb_strtolower($a->name)] <=> [$a->matches(), mb_strtolower($b->name)]);

        $totals = new TeamOpponentRecordViewData(
            0,
            '',
            array_sum(array_map(static fn (TeamOpponentRecordViewData $r): int => $r->won, $records)),
            array_sum(array_map(static fn (TeamOpponentRecordViewData $r): int => $r->drawn, $records)),
            array_sum(array_map(static fn (TeamOpponentRecordViewData $r): int => $r->lost, $records)),
            array_sum(array_map(static fn (TeamOpponentRecordViewData $r): int => $r->change, $records)),
            null,
        );

        return [$records, $totals];
    }

    /**
     * The current rating of each member, like on their player page: the
     * latest rated match, or the start rating before the first one.
     *
     * @return array<int, int>
     */
    private function memberRatings(TeamEntity $team): array
    {
        $memberIds = [];
        foreach ($team->members as $member) {
            if ($member->id !== null) {
                $memberIds[] = $member->id;
            }
        }
        $ratings = $this->participationRepository->findLatestRatingsForUsers($memberIds);

        return array_replace(array_fill_keys($memberIds, $this->eloCalculator->getDefaultRating()), $ratings);
    }

    private static function countsForTeam(MatchResultEntity $result): bool
    {
        return MatchRatingService::ratesTeams($result->match);
    }

    private static function countsForPlayer(MatchResultEntity $result): bool
    {
        return $result->match->type === MatchTypeEnum::OFFICIAL && $result->match->results->count() === 2;
    }

    /**
     * The team's place among the active teams by current rating (shared
     * ratings share a place), or null if it is not one of them (inactive or
     * deactivated), and the number of active teams. Teams without a rated
     * match stand at the start rating, like on the team list.
     *
     * @return array{?int, int}
     */
    private function rank(int $teamId, int $rating, int $startRating): array
    {
        $ratings = $this->matchResultRepository->findLatestRatingsPerTeam();
        $lastMatches = $this->matchResultRepository->findLastMatchTimesPerTeam();
        $now = new DateTimeImmutable();

        // Only active teams are ranked, as on the team list's Active tab.
        $higher = 0;
        $ranked = 0;
        $isRanked = false;
        foreach ($this->teamRepository->findAllNotDeactivated() as $other) {
            if (!$this->activityScore->isCurrent($lastMatches[$other->id] ?? null, $other->created, $now)) {
                continue;
            }
            $ranked++;
            if ($other->id === $teamId) {
                $isRanked = true;
            } elseif (($ratings[$other->id] ?? $startRating) > $rating) {
                $higher++;
            }
        }

        return [$isRanked ? $higher + 1 : null, $ranked];
    }

    /**
     * The player page: the player's record, rating, and rating line, and the
     * matches they were in the line-up of, paged and sorted as the team
     * page's. Null when $page is past the last page (an empty list has page 1).
     */
    public function getPlayerPageViewData(int $userId, TeamMatchSortEnum $sort, int $page): ?PlayerPageViewData
    {
        $history = $this->participationRepository->findPlayerHistory($userId);
        $pagination = new PaginationViewData($page, self::MATCHES_PER_PAGE, count($history));
        if ($pagination->isOutOfRange()) {
            return null;
        }

        $rows = array_map(
            fn (MatchParticipationEntity $participation): TeamMatchRowViewData => $this->toRow($participation->matchResult, true, $participation),
            $history,
        );

        return new PlayerPageViewData(
            $this->playerForm($history, $rows),
            array_slice(self::sorted($rows, $sort), $pagination->offset(), $pagination->perPage),
            $pagination,
            $sort,
        );
    }

    /**
     * @param list<MatchParticipationEntity> $history in played order
     * @param list<TeamMatchRowViewData> $rows the same matches, with the player's own ratings
     */
    private function playerForm(array $history, array $rows): PlayerFormViewData
    {
        $startRating = $this->eloCalculator->getDefaultRating();
        $rated = array_values(array_filter($rows, static fn (TeamMatchRowViewData $row): bool => $row->ratingAfter !== null));
        $steps = array_map(static fn (TeamMatchRowViewData $row): array => ['date' => $row->timestamp, 'rating' => (int) $row->ratingAfter], $rated);
        // A line needs two steps at least: one rated match is a sentence.
        $hasLine = count($steps) >= 2;

        return new PlayerFormViewData(
            rating: $steps === [] ? $startRating : $steps[array_key_last($steps)]['rating'],
            startRating: $startRating,
            record: $this->record(array_map(static fn (MatchParticipationEntity $participation): MatchResultEntity => $participation->matchResult, $history), self::countsForPlayer(...)),
            ratedMatches: count($steps),
            ratingLines: $hasLine ? $this->ratingLineBuilder->buildSizes($startRating, $steps) : [],
            lineMatches: $hasLine ? $rated : [],
        );
    }

    /**
     * @param list<TeamMatchRowViewData> $rows in played order
     * @return list<TeamMatchRowViewData>
     */
    private static function sorted(array $rows, TeamMatchSortEnum $sort): array
    {
        usort($rows, static fn (TeamMatchRowViewData $a, TeamMatchRowViewData $b): int => match ($sort->column()) {
            // Entry order is the match id; played order breaks ties by id, like the history.
            'no' => $a->matchId <=> $b->matchId,
            default => [$a->timestamp, $a->matchId] <=> [$b->timestamp, $b->matchId],
        });

        return $sort->isDescending() ? array_reverse($rows) : $rows;
    }

    /**
     * @param bool $withEntry also who entered the match and when, for the team page
     * @param MatchParticipationEntity|null $player on the player page: the change and rating are the player's, and the row names their side
     */
    private function toRow(MatchResultEntity $result, bool $withEntry = false, ?MatchParticipationEntity $player = null): TeamMatchRowViewData
    {
        $match = $result->match;
        $results = array_values($match->results->toArray());
        $teamCount = count($results);
        $scores = array_map(static fn (MatchResultEntity $other): int => $other->score, $results);
        $ownIndex = (int) array_search($result, $results, true);

        $opponents = [];
        foreach ($results as $other) {
            if ($other !== $result) {
                $opponents[] = self::side($other);
            }
        }

        [$old, $new] = $player === null ? [$result->oldRating, $result->newRating] : [$player->oldRating, $player->newRating];
        $rated = $match->type->isRated() && $new !== null;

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
            change: $rated && $old !== null ? $new - $old : null,
            ratingAfter: $rated ? $new : null,
            enteredBy: $withEntry ? new ParticipantViewData((int) $match->createdBy->id, $match->createdBy->username) : null,
            enteredAt: $withEntry ? $match->createdAt : null,
            daysEnteredLate: $withEntry ? MatchViewData::lateDays($match->timestamp, $match->duration, $match->createdAt) : null,
            side: $player === null ? null : self::side($result),
        );
    }

    /** @return array{id: int|null, name: string, color: string|null} */
    private static function side(MatchResultEntity $result): array
    {
        return ['id' => $result->team?->id, 'name' => $result->sideName(), 'color' => $result->teamColor];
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
