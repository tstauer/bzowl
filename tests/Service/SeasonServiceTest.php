<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SeasonListItemViewData;
use App\Dto\SeasonPlayerActivityViewData;
use App\Dto\SeasonStandingRowViewData;
use App\Entity\MatchEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\SeasonPeriodEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Service\ActivityScore;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\MatchRanking;
use App\Service\Season;
use App\Service\SeasonCalendar;
use App\Service\SeasonParameters;
use App\Service\SeasonService;
use App\Service\SeasonStandingsCalculator;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SeasonServiceTest extends TestCase
{
    private const string NOW = '2026-10-05T09:00:00+00:00';
    private const string FIRST_MATCH = '2026-02-14T19:00:00+00:00';

    public function testStandingsShowTeamNamesPointsAndTheRatingAtSeasonEnd(): void
    {
        $season = new Season(SeasonPeriodEnum::SUMMER, 2026);
        $matchResultRepository = $this->createMock(MatchResultRepository::class);
        $matchResultRepository->expects($this->once())->method('findOfficialScoresBetween')
            ->with($season->startsAt, $season->endsAt)
            ->willReturn([
                101 => [1 => 3, 2 => 1],
                102 => [2 => 2, 3 => 2],
            ]);
        $matchResultRepository->expects($this->once())->method('findLatestRatingsPerTeam')
            ->with($season->endsAt)
            ->willReturn([1 => 1225, 2 => 1190]);

        $viewData = $this->buildService(
            matchResultRepository: $matchResultRepository,
            teams: [$this->team(1, 'Alpha'), $this->team(2, 'Bravo'), $this->team(3, 'Charlie', deactivated: true)],
        )->getViewData($season, new DateTimeImmutable(self::NOW));

        $this->assertSame(['Alpha', 'Bravo', 'Charlie'], array_map(
            static fn(SeasonStandingRowViewData $row): string => $row->teamName,
            $viewData->standings,
        ));
        [$alpha, $bravo, $charlie] = $viewData->standings;
        $this->assertSame([1, 1, 1, 0, 0, 4], [$alpha->position, $alpha->played, $alpha->wins, $alpha->draws, $alpha->losses, $alpha->points]);
        $this->assertSame([2, 2, 0, 1, 1, 3], [$bravo->position, $bravo->played, $bravo->wins, $bravo->draws, $bravo->losses, $bravo->points]);
        $this->assertSame(1225, $alpha->rating);
        // A team without a rated match before the season end shows the starting rating.
        $this->assertSame(1200, $charlie->rating);
        $this->assertTrue($charlie->isDeactivated);
        $this->assertFalse($alpha->isDeactivated);
    }

    public function testTeamsSharingAPositionAreListedByName(): void
    {
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findOfficialScoresBetween')->willReturn([
            101 => [7 => 1, 8 => 1],
        ]);

        $viewData = $this->buildService(
            matchResultRepository: $matchResultRepository,
            teams: [$this->team(7, 'Zulu'), $this->team(8, 'Echo')],
        )->getViewData(new Season(SeasonPeriodEnum::SUMMER, 2026), new DateTimeImmutable(self::NOW));

        $this->assertSame(['Echo', 'Zulu'], array_map(
            static fn(SeasonStandingRowViewData $row): string => $row->teamName,
            $viewData->standings,
        ));
        $this->assertSame([1, 1], array_map(static fn(SeasonStandingRowViewData $row): int => $row->position, $viewData->standings));
    }

    public function testPlayerLeaderboardRanksBySeasonActivity(): void
    {
        $season = new Season(SeasonPeriodEnum::SUMMER, 2026);
        $participationRepository = $this->createMock(MatchParticipationRepository::class);
        $participationRepository->expects($this->once())->method('findActivityRowsBetween')
            ->with($season->startsAt, $season->endsAt)
            ->willReturn([
                $this->activityRow(5, 'kestrel', MatchTypeEnum::OFFICIAL, 'PT30M'),
                $this->activityRow(6, 'bolt', MatchTypeEnum::FUN, 'PT15M'),
                $this->activityRow(5, 'kestrel', MatchTypeEnum::FUN, 'PT15M'),
                $this->activityRow(7, 'anvil', MatchTypeEnum::OFFICIAL, 'PT15M'),
            ]);

        $viewData = $this->buildService(participationRepository: $participationRepository)
            ->getViewData($season, new DateTimeImmutable(self::NOW));

        $this->assertSame(['kestrel', 'anvil', 'bolt'], array_map(
            static fn(SeasonPlayerActivityViewData $row): string => $row->username,
            $viewData->players,
        ));
        [$kestrel, $anvil, $bolt] = $viewData->players;
        $this->assertSame(1, $kestrel->position);
        $this->assertEqualsWithDelta(3.0, $kestrel->activity, 0.0001);
        $this->assertSame([1, 1], [$kestrel->officialMatches, $kestrel->funMatches]);
        // Equal activity shares a position; the names keep a stable order.
        $this->assertSame([2, 2], [$anvil->position, $bolt->position]);
        $this->assertSame([0, 1], [$bolt->officialMatches, $bolt->funMatches]);
        $this->assertSame(3, $viewData->activePlayers());
    }

    public function testCountsTheSeasonsMatchesAndTeams(): void
    {
        $matchRepository = $this->createStub(MatchRepository::class);
        $matchRepository->method('findFirst')->willReturn($this->matchAt(self::FIRST_MATCH));
        $matchRepository->method('countByTypeBetween')->willReturn(['official' => 12, 'fun' => 5]);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findOfficialScoresBetween')->willReturn([101 => [1 => 1, 2 => 0]]);

        $viewData = $this->buildService(matchRepository: $matchRepository, matchResultRepository: $matchResultRepository, teams: [
            $this->team(1, 'Alpha'),
            $this->team(2, 'Bravo'),
        ])->getViewData(new Season(SeasonPeriodEnum::SUMMER, 2026), new DateTimeImmutable(self::NOW));

        $this->assertSame(12, $viewData->officialMatches);
        $this->assertSame(5, $viewData->funMatches);
        $this->assertSame(2, $viewData->activeTeams());
    }

    public function testTheScoringRuleTravelsWithTheSeason(): void
    {
        $viewData = $this->buildService(parameters: new SeasonParameters(pointsWin: 3, pointsDraw: 1, pointsLoss: 0))
            ->getViewData(new Season(SeasonPeriodEnum::SUMMER, 2026), new DateTimeImmutable(self::NOW));

        $this->assertSame([3, 1, 0], [$viewData->pointsWin, $viewData->pointsDraw, $viewData->pointsLoss]);
    }

    public function testTheRunningSeasonLinksBackButNotForward(): void
    {
        $viewData = $this->buildService()->getViewData(new Season(SeasonPeriodEnum::FALL, 2026), new DateTimeImmutable(self::NOW));

        $this->assertTrue($viewData->isRunning);
        $this->assertSame('summer-2026', $viewData->previousSlug);
        $this->assertNull($viewData->nextSlug);
    }

    public function testTheFirstSeasonHasNoPredecessor(): void
    {
        $viewData = $this->buildService()->getViewData(new Season(SeasonPeriodEnum::WINTER, 2026), new DateTimeImmutable(self::NOW));

        $this->assertFalse($viewData->isRunning);
        $this->assertNull($viewData->previousSlug);
        $this->assertSame('spring-2026', $viewData->nextSlug);
    }

    public function testFindAvailableOnlyAcceptsSeasonsOfThePlayedHistory(): void
    {
        $service = $this->buildService();
        $now = new DateTimeImmutable(self::NOW);

        $this->assertSame('summer-2026', $service->findAvailable('summer-2026', $now)?->slug());
        $this->assertNull($service->findAvailable('fall-2025', $now), 'before the first match');
        $this->assertNull($service->findAvailable('winter-2027', $now), 'in the future');
        $this->assertNull($service->findAvailable('autumn-2026', $now), 'malformed');
    }

    public function testPastSeasonsListEndedSeasonsNewestFirstWithTheirWinners(): void
    {
        $matchResultRepository = $this->createStub(MatchResultRepository::class);
        $matchResultRepository->method('findOfficialScoresBetween')->willReturnCallback(
            static fn(DateTimeImmutable $from): array => match ($from->format('Y-m')) {
                // Summer: Alpha and Bravo each win once against Charlie, a shared first place.
                '2026-07' => [201 => [1 => 2, 3 => 0], 202 => [2 => 4, 3 => 1]],
                '2026-04' => [101 => [1 => 1, 2 => 0]],
                default => [],
            },
        );
        $matchRepository = $this->createStub(MatchRepository::class);
        $matchRepository->method('findFirst')->willReturn($this->matchAt(self::FIRST_MATCH));
        $matchRepository->method('countByTypeBetween')->willReturn(['official' => 2, 'fun' => 1]);

        $pastSeasons = $this->buildService(matchRepository: $matchRepository, matchResultRepository: $matchResultRepository, teams: [
            $this->team(1, 'Alpha'),
            $this->team(2, 'Bravo'),
            $this->team(3, 'Charlie'),
        ])->getPastSeasons(new DateTimeImmutable(self::NOW));

        $this->assertSame(['summer-2026', 'spring-2026', 'winter-2026'], array_map(
            static fn(SeasonListItemViewData $item): string => $item->slug,
            $pastSeasons,
        ));
        $this->assertSame(['Alpha', 'Bravo'], $pastSeasons[0]->winners);
        $this->assertSame(4, $pastSeasons[0]->winnerPoints);
        $this->assertSame(2, $pastSeasons[0]->officialMatches);
        $this->assertSame([], $pastSeasons[2]->winners, 'a season without official matches has no winner');
        $this->assertNull($pastSeasons[2]->winnerPoints);
    }

    /**
     * @param list<TeamEntity> $teams
     */
    private function buildService(
        ?MatchRepository $matchRepository = null,
        ?MatchResultRepository $matchResultRepository = null,
        ?MatchParticipationRepository $participationRepository = null,
        array $teams = [],
        SeasonParameters $parameters = new SeasonParameters(),
    ): SeasonService {
        if ($matchRepository === null) {
            $matchRepository = $this->createStub(MatchRepository::class);
            $matchRepository->method('findFirst')->willReturn($this->matchAt(self::FIRST_MATCH));
            $matchRepository->method('countByTypeBetween')->willReturn(['official' => 0, 'fun' => 0]);
        }

        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findBy')->willReturn($teams);

        return new SeasonService(
            $matchRepository,
            $matchResultRepository ?? $this->createStub(MatchResultRepository::class),
            $participationRepository ?? $this->createStub(MatchParticipationRepository::class),
            $teamRepository,
            new SeasonCalendar(),
            new SeasonStandingsCalculator(new MatchRanking(), $parameters),
            new ActivityScore(),
            $parameters,
            new EloCalculator(new EloParameters()),
        );
    }

    private function team(int $id, string $name, bool $deactivated = false): TeamEntity
    {
        $team = new TeamEntity(null);
        $team->id = $id;
        $team->name = $name;
        $team->isDeactivated = $deactivated;

        return $team;
    }

    private function matchAt(string $playedAt): MatchEntity
    {
        $match = new MatchEntity(new UserEntity());
        $match->timestamp = new DateTimeImmutable($playedAt);

        return $match;
    }

    /** @return array{userId: int, username: string, type: MatchTypeEnum, duration: DateInterval} */
    private function activityRow(int $userId, string $username, MatchTypeEnum $type, string $duration): array
    {
        return ['userId' => $userId, 'username' => $username, 'type' => $type, 'duration' => new DateInterval($duration)];
    }
}
