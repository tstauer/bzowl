<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\MatchOutcomeEnum;
use App\Service\MatchRanking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MatchRankingTest extends TestCase
{
    private MatchRanking $ranking;

    protected function setUp(): void
    {
        $this->ranking = new MatchRanking();
    }

    /** @param list<int> $scores @param list<int> $expectedRanks */
    #[DataProvider('provideRanks')]
    public function testRanks(array $scores, array $expectedRanks): void
    {
        $this->assertSame($expectedRanks, $this->ranking->ranks($scores));
    }

    public static function provideRanks(): iterable
    {
        yield 'two teams' => [[3, 1], [1, 2]];
        yield 'two tied teams share rank 1' => [[2, 2], [1, 1]];
        yield 'negative tied scores share rank 1' => [[-3, -3], [1, 1]];
        yield 'three tied teams' => [[2, 2, 2], [1, 1, 1]];
        yield 'shared win skips a rank' => [[-2, 1, -6, 1], [3, 1, 4, 1]];
        yield 'strictly descending' => [[1, 2, 3], [3, 2, 1]];
        yield 'single team' => [[5], [1]];
        yield 'no teams' => [[], []];
    }

    /** @param list<int> $scores */
    #[DataProvider('provideDraws')]
    public function testIsDraw(array $scores, bool $expected): void
    {
        $this->assertSame($expected, $this->ranking->isDraw($scores));
    }

    public static function provideDraws(): iterable
    {
        yield 'classic draw' => [[2, 2], true];
        yield 'scoreless draw' => [[0, 0], true];
        yield 'negative draw' => [[-3, -3], true];
        yield 'three-way draw' => [[2, 2, 2], true];
        yield 'tied leaders are a shared win, not a draw' => [[2, 2, -1], false];
        yield 'clear result' => [[3, 1], false];
        yield 'single team cannot draw' => [[5], false];
        yield 'no teams' => [[], false];
    }

    /** @param list<int> $scores @param list<int> $expected */
    #[DataProvider('provideWinners')]
    public function testWinnerIndexes(array $scores, array $expected): void
    {
        $this->assertSame($expected, $this->ranking->winnerIndexes($scores));
    }

    public static function provideWinners(): iterable
    {
        yield 'clear winner' => [[3, 1], [0]];
        yield 'second team wins' => [[1, 3], [1]];
        yield 'shared win' => [[-2, 1, -6, 1], [1, 3]];
        yield 'tied leaders with more teams' => [[2, 2, -1], [0, 1]];
        yield 'draw has no winners' => [[2, 2], []];
        yield 'single team has no winner' => [[5], []];
        yield 'no teams' => [[], []];
    }

    /**
     * Cross-check: the pairwise rule that feeds ELO ratings and the list rule that
     * drives match views must always agree on what a draw is (0.5 points <=> isDraw).
     */
    #[DataProvider('provideScorePairsForCrossCheck')]
    public function testPairwiseOutcomeAndListViewAgreeOnDraws(int $scoreA, int $scoreB): void
    {
        $outcome = MatchOutcomeEnum::fromScores($scoreA, $scoreB);
        $pairwiseIsDraw = $outcome === MatchOutcomeEnum::DRAW;

        $this->assertSame($pairwiseIsDraw, $this->ranking->isDraw([$scoreA, $scoreB]));
        $this->assertSame($pairwiseIsDraw, $outcome->score() === 0.5);
    }

    public static function provideScorePairsForCrossCheck(): iterable
    {
        yield 'scoreless draw' => [0, 0];
        yield 'played-out draw' => [2, 2];
        yield 'negative draw' => [-3, -3];
        yield 'clear win' => [3, 1];
        yield 'clear loss' => [1, 3];
        yield 'shutout' => [0, 5];
    }
}
