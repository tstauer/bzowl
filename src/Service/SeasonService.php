<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\SeasonListItemViewData;
use App\Dto\SeasonPlayerActivityViewData;
use App\Dto\SeasonStandingRowViewData;
use App\Dto\SeasonViewData;
use App\Entity\TeamEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use DateTimeImmutable;

/**
 * Builds what a season page shows. Everything is derived from the recorded
 * matches on each request, so a match entered late, corrected, or deleted
 * shows up in the season at once and nothing has to be recalculated.
 */
final readonly class SeasonService
{
    public function __construct(
        private MatchRepository $matchRepository,
        private MatchResultRepository $matchResultRepository,
        private MatchParticipationRepository $participationRepository,
        private TeamRepository $teamRepository,
        private SeasonCalendar $calendar,
        private SeasonStandingsCalculator $standingsCalculator,
        private ActivityScore $activityScore,
        private SeasonParameters $parameters,
        private EloCalculator $eloCalculator,
    ) {
    }

    public function current(DateTimeImmutable $now): Season
    {
        return $this->calendar->current($now);
    }

    /**
     * The season behind a URL slug, or null when the league has no such season.
     */
    public function findAvailable(string $slug, DateTimeImmutable $now): ?Season
    {
        $season = Season::fromSlug($slug);
        if ($season === null || !$this->calendar->isAvailable($season, $this->firstMatchAt(), $now)) {
            return null;
        }

        return $season;
    }

    public function getViewData(Season $season, DateTimeImmutable $now): SeasonViewData
    {
        $firstMatchAt = $this->firstMatchAt();
        $previous = $season->previous();
        $next = $season->next();
        $matchCounts = $this->matchRepository->countByTypeBetween($season->startsAt, $season->endsAt);

        return new SeasonViewData(
            $season->slug(),
            $season->period,
            $season->year,
            $season->contains($now),
            $this->calendar->isAvailable($previous, $firstMatchAt, $now) ? $previous->slug() : null,
            $this->calendar->isAvailable($next, $firstMatchAt, $now) ? $next->slug() : null,
            $this->parameters->pointsWin,
            $this->parameters->pointsDraw,
            $this->parameters->pointsLoss,
            $this->buildStandings($season),
            $this->buildPlayerLeaderboard($season),
            $matchCounts[MatchTypeEnum::OFFICIAL->value] ?? 0,
            $matchCounts[MatchTypeEnum::FUN->value] ?? 0,
        );
    }

    /**
     * Every season before the current one, newest first, with its winners.
     *
     * @return list<SeasonListItemViewData>
     */
    public function getPastSeasons(DateTimeImmutable $now): array
    {
        $seasons = $this->calendar->seasonsSince($this->firstMatchAt(), $now);
        array_shift($seasons);

        $items = [];
        foreach ($seasons as $season) {
            $standings = $this->standingsCalculator->calculate(
                $this->matchResultRepository->findOfficialScoresBetween($season->startsAt, $season->endsAt),
            );
            $leaders = array_values(array_filter($standings, static fn(SeasonStanding $standing): bool => $standing->position === 1));
            $teams = $this->teamsById(array_map(static fn(SeasonStanding $standing): int => $standing->teamId, $leaders));
            $winners = array_map(static fn(SeasonStanding $standing): string => $teams[$standing->teamId]->name ?? '', $leaders);
            sort($winners, SORT_NATURAL | SORT_FLAG_CASE);

            $items[] = new SeasonListItemViewData(
                $season->slug(),
                $season->period,
                $season->year,
                $this->matchRepository->countByTypeBetween($season->startsAt, $season->endsAt)[MatchTypeEnum::OFFICIAL->value] ?? 0,
                $winners,
                $leaders[0]->points ?? null,
            );
        }

        return $items;
    }

    /**
     * @return list<SeasonStandingRowViewData>
     */
    private function buildStandings(Season $season): array
    {
        $standings = $this->standingsCalculator->calculate(
            $this->matchResultRepository->findOfficialScoresBetween($season->startsAt, $season->endsAt),
        );
        if ($standings === []) {
            return [];
        }

        $teams = $this->teamsById(array_map(static fn(SeasonStanding $standing): int => $standing->teamId, $standings));
        // A past season shows each team's rating when the season ended; for the
        // running season that cut-off lies in the future, so it is today's rating.
        $ratings = $this->matchResultRepository->findLatestRatingsPerTeam($season->endsAt);

        $rows = array_map(fn(SeasonStanding $standing): SeasonStandingRowViewData => new SeasonStandingRowViewData(
            $standing->position,
            $standing->teamId,
            $teams[$standing->teamId]->name ?? '',
            $teams[$standing->teamId]->isDeactivated ?? false,
            $standing->played,
            $standing->wins,
            $standing->draws,
            $standing->losses,
            $standing->points,
            $ratings[$standing->teamId] ?? $this->eloCalculator->getDefaultRating(),
        ), $standings);

        usort($rows, static fn(SeasonStandingRowViewData $a, SeasonStandingRowViewData $b): int => [$a->position, strtolower($a->teamName)]
            <=> [$b->position, strtolower($b->teamName)]);

        return $rows;
    }

    /**
     * @return list<SeasonPlayerActivityViewData>
     */
    private function buildPlayerLeaderboard(Season $season): array
    {
        /** @var array<int, array{username: string, durations: list<\DateInterval>, official: int, fun: int}> $players */
        $players = [];
        foreach ($this->participationRepository->findActivityRowsBetween($season->startsAt, $season->endsAt) as $row) {
            $players[$row['userId']] ??= ['username' => $row['username'], 'durations' => [], 'official' => 0, 'fun' => 0];
            $players[$row['userId']]['durations'][] = $row['duration'];
            $players[$row['userId']][$row['type'] === MatchTypeEnum::OFFICIAL ? 'official' : 'fun']++;
        }

        $rows = [];
        foreach ($players as $userId => $player) {
            $rows[] = [
                'userId' => $userId,
                'username' => $player['username'],
                // Rounded so that sums of thirds (20-minute matches) still tie exactly.
                'activity' => round($this->activityScore->totalFor($player['durations']), 6),
                'official' => $player['official'],
                'fun' => $player['fun'],
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [$b['activity'], strtolower($a['username'])]
            <=> [$a['activity'], strtolower($b['username'])]);

        $leaderboard = [];
        $position = 0;
        $previousActivity = null;
        foreach ($rows as $index => $row) {
            if ($row['activity'] !== $previousActivity) {
                $position = $index + 1;
                $previousActivity = $row['activity'];
            }
            $leaderboard[] = new SeasonPlayerActivityViewData(
                $position,
                $row['userId'],
                $row['username'],
                $row['activity'],
                $row['official'],
                $row['fun'],
            );
        }

        return $leaderboard;
    }

    /**
     * @param list<int> $teamIds
     * @return array<int, TeamEntity>
     */
    private function teamsById(array $teamIds): array
    {
        if ($teamIds === []) {
            return [];
        }

        $teams = [];
        foreach ($this->teamRepository->findBy(['id' => $teamIds]) as $team) {
            $teams[$team->id] = $team;
        }

        return $teams;
    }

    private function firstMatchAt(): ?DateTimeImmutable
    {
        return $this->matchRepository->findFirst()?->timestamp;
    }
}
