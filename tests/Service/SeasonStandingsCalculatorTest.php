<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MatchRanking;
use App\Service\SeasonParameters;
use App\Service\SeasonStanding;
use App\Service\SeasonStandingsCalculator;
use PHPUnit\Framework\TestCase;

class SeasonStandingsCalculatorTest extends TestCase
{
    private const int ALPHA = 1;
    private const int BRAVO = 2;
    private const int CHARLIE = 3;
    private const int DELTA = 4;

    public function testDefaultPointsAreFourForAWinTwoForADrawOneForALoss(): void
    {
        $parameters = new SeasonParameters();

        $this->assertSame(4, $parameters->pointsWin);
        $this->assertSame(2, $parameters->pointsDraw);
        $this->assertSame(1, $parameters->pointsLoss);
    }

    public function testCountsResultsAndPointsPerTeam(): void
    {
        $standings = $this->calculate([
            [self::ALPHA => 5, self::BRAVO => 2],
            [self::ALPHA => 3, self::BRAVO => 3],
            [self::BRAVO => 4, self::ALPHA => 1],
        ]);

        $this->assertRow($standings[self::ALPHA], played: 3, wins: 1, draws: 1, losses: 1, points: 7);
        $this->assertRow($standings[self::BRAVO], played: 3, wins: 1, draws: 1, losses: 1, points: 7);
    }

    public function testPointsFollowTheLeagueParameters(): void
    {
        $standings = $this->calculate(
            [[self::ALPHA => 2, self::BRAVO => 0], [self::ALPHA => 1, self::BRAVO => 1]],
            new SeasonParameters(pointsWin: 3, pointsDraw: 1, pointsLoss: 0),
        );

        $this->assertSame(4, $standings[self::ALPHA]->points);
        $this->assertSame(1, $standings[self::BRAVO]->points);
    }

    public function testOrdersByPoints(): void
    {
        $standings = $this->calculate([
            [self::ALPHA => 0, self::BRAVO => 3],
            [self::BRAVO => 2, self::CHARLIE => 1],
            [self::CHARLIE => 4, self::ALPHA => 1],
        ]);

        $this->assertSame([self::BRAVO, self::CHARLIE, self::ALPHA], array_keys($standings));
        $this->assertSame([1, 2, 3], $this->positions($standings));
    }

    /**
     * A win and two draws can be worth the same; the win ranks higher because
     * it is the stronger result.
     */
    public function testEqualPointsGoToTheTeamWithMoreWins(): void
    {
        $standings = $this->calculate([
            [self::ALPHA => 3, self::DELTA => 0],
            [self::BRAVO => 1, self::CHARLIE => 1],
            [self::BRAVO => 2, self::CHARLIE => 2],
        ], new SeasonParameters(pointsWin: 4, pointsDraw: 2, pointsLoss: 0));

        $this->assertSame(1, $standings[self::ALPHA]->position);
        $this->assertSame(2, $standings[self::BRAVO]->position);
        $this->assertSame(2, $standings[self::CHARLIE]->position);
        $this->assertSame(4, $standings[self::DELTA]->position);
    }

    /**
     * When a loss earns a point, one draw and two losses are worth the same;
     * the draw ranks higher because the team did not lose that match.
     */
    public function testEqualPointsAndWinsGoToTheTeamWithMoreDraws(): void
    {
        $standings = $this->calculate([
            [self::ALPHA => 1, self::BRAVO => 1],
            [self::CHARLIE => 0, self::DELTA => 1],
            [self::CHARLIE => 0, self::DELTA => 2],
        ]);

        $this->assertSame([self::DELTA, self::ALPHA, self::BRAVO, self::CHARLIE], array_keys($standings));
        $this->assertSame([1, 2, 2, 4], $this->positions($standings));
    }

    public function testTeamsEqualOnPointsWinsAndDrawsShareAPosition(): void
    {
        $standings = $this->calculate([
            [self::ALPHA => 3, self::CHARLIE => 0],
            [self::BRAVO => 3, self::CHARLIE => 0],
        ]);

        $this->assertSame(1, $standings[self::ALPHA]->position);
        $this->assertSame(1, $standings[self::BRAVO]->position);
        $this->assertSame(3, $standings[self::CHARLIE]->position);
    }

    public function testTiedLeadersOfAThreeTeamMatchShareTheWin(): void
    {
        $standings = $this->calculate([[self::ALPHA => 2, self::BRAVO => 2, self::CHARLIE => -1]]);

        $this->assertRow($standings[self::ALPHA], played: 1, wins: 1, draws: 0, losses: 0, points: 4);
        $this->assertRow($standings[self::BRAVO], played: 1, wins: 1, draws: 0, losses: 0, points: 4);
        $this->assertRow($standings[self::CHARLIE], played: 1, wins: 0, draws: 0, losses: 1, points: 1);
    }

    public function testAllTeamsLevelIsADrawForEveryone(): void
    {
        $standings = $this->calculate([[self::ALPHA => 2, self::BRAVO => 2, self::CHARLIE => 2]]);

        foreach ([self::ALPHA, self::BRAVO, self::CHARLIE] as $team) {
            $this->assertRow($standings[$team], played: 1, wins: 0, draws: 1, losses: 0, points: 2);
        }
    }

    public function testAMatchWithoutAnOpponentCountsForNobody(): void
    {
        $this->assertSame([], $this->calculate([[self::ALPHA => 3]]));
    }

    public function testAnEmptySeasonHasNoStandings(): void
    {
        $this->assertSame([], $this->calculate([]));
    }

    /**
     * @param list<array<int, int>> $matches per match: team id => score
     * @return array<int, SeasonStanding> keyed by team id, in standings order
     */
    private function calculate(array $matches, SeasonParameters $parameters = new SeasonParameters()): array
    {
        $standings = new SeasonStandingsCalculator(new MatchRanking(), $parameters)->calculate($matches);

        $byTeam = [];
        foreach ($standings as $standing) {
            $byTeam[$standing->teamId] = $standing;
        }

        return $byTeam;
    }

    /** @param array<int, SeasonStanding> $standings @return list<int> */
    private function positions(array $standings): array
    {
        return array_values(array_map(static fn(SeasonStanding $standing): int => $standing->position, $standings));
    }

    private function assertRow(SeasonStanding $standing, int $played, int $wins, int $draws, int $losses, int $points): void
    {
        $this->assertSame(
            ['played' => $played, 'wins' => $wins, 'draws' => $draws, 'losses' => $losses, 'points' => $points],
            ['played' => $standing->played, 'wins' => $standing->wins, 'draws' => $standing->draws, 'losses' => $standing->losses, 'points' => $standing->points],
        );
    }
}
