<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\MatchOutcomeEnum;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use DateInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EloCalculatorTest extends TestCase
{
    /**
     * Rounding rule under test: changes round to the nearest integer (0.5
     * rounds away from zero), and any non-zero expectation gap moves the
     * rating by at least one point (-3.7 becomes -4, 37.5 becomes 38). The
     * duration factor is applied to the raw change before rounding.
     */
    #[DataProvider('provideMatches')]
    public function testCalculateNewRatings(
        int $ratingA,
        int $ratingB,
        int $scoreA,
        int $scoreB,
        string $duration,
        int $expectedChange,
        int $expectedRatingA,
        int $expectedRatingB,
    ): void {
        $calculator = new EloCalculator(new EloParameters());

        $result = $calculator->calculateNewRatings($ratingA, $ratingB, $scoreA, $scoreB, new DateInterval($duration));

        $this->assertSame($expectedChange, $result['change']);
        $this->assertSame($expectedRatingA, $result['ratingA']);
        $this->assertSame($expectedRatingB, $result['ratingB']);
    }

    public static function provideMatches(): iterable
    {
        yield 'even teams, A wins' => [1200, 1200, 3, 1, 'PT30M', 25, 1225, 1175];
        yield 'even teams, draw' => [1200, 1200, 2, 2, 'PT30M', 0, 1200, 1200];
        yield 'even teams, A loses' => [1200, 1200, 1, 3, 'PT30M', -25, 1175, 1225];
        yield '20-minute match counts two thirds' => [1200, 1200, 3, 1, 'PT20M', 17, 1217, 1183]; // 25 × 2/3 ≈ 16.67 → 17
        yield 'expected win still gains the minimum point' => [1900, 1200, 3, 1, 'PT30M', 1, 1901, 1199];
        yield 'favorite win rounds up to the nearest integer' => [1300, 1200, 3, 1, 'PT30M', 18, 1318, 1182]; // raw 17.997 → 18
        yield 'fractional loss rounds away from zero' => [1200, 1639, 0, 3, 'PT30M', -4, 1196, 1643]; // raw -3.697 → -4
        yield 'draw against slightly weaker team costs the minimum point' => [1203, 1200, 2, 2, 'PT30M', -1, 1202, 1201];
        yield 'draw against slightly stronger team gains the minimum point' => [1197, 1200, 2, 2, 'PT30M', 1, 1198, 1199];
        yield 'duration adjustment applies before rounding' => [1600, 1200, 3, 1, 'PT20M', 3, 1603, 1197];
    }

    /**
     * League parameters are configurable: a custom full-score duration or K-factor
     * scales the outcome without touching the calculator. Even teams at 1200/1200
     * have a raw change of exactly 25 before the duration factor.
     */
    #[DataProvider('provideCustomParameters')]
    public function testCalculateNewRatingsWithCustomParameters(
        EloParameters $parameters,
        string $duration,
        int $expectedChange,
    ): void {
        $calculator = new EloCalculator($parameters);

        $result = $calculator->calculateNewRatings(1200, 1200, 3, 1, new DateInterval($duration));

        $this->assertSame($expectedChange, $result['change']);
    }

    public static function provideCustomParameters(): iterable
    {
        yield 'longer match scores proportionally more' => [new EloParameters(), 'PT45M', 38]; // 25 × 45/30 = 37.5 → 38
        yield 'one-hour match doubles' => [new EloParameters(), 'PT1H', 50]; // 25 × 2.0
        yield 'short match scores proportionally less' => [new EloParameters(), 'PT10M', 8]; // 25 × 10/30 ≈ 8.33 → 8
        yield 'zero-length match scores nothing' => [new EloParameters(), 'PT0M', 0];
        yield 'custom full-score duration' => [new EloParameters(fullScoreDurationMinutes: 60), 'PT30M', 13]; // 25 × 0.5 = 12.5 → 13
        yield 'custom K-factor' => [new EloParameters(kFactor: 25), 'PT30M', 13]; // 12.5 → 13
    }

    /**
     * Nearest-integer rounding keeps the applied change within half a point of
     * the ideal (unrounded) change. The only deliberate exception is the
     * one-point minimum: a non-zero expectation gap below one point is raised
     * to exactly one point.
     */
    #[DataProvider('provideIdealDeviationCases')]
    public function testAppliedChangeStaysWithinHalfAPointOfTheIdealChange(
        int $ratingA,
        int $ratingB,
        int $scoreA,
        int $scoreB,
    ): void {
        $calculator = new EloCalculator(new EloParameters());

        $result = $calculator->calculateNewRatings($ratingA, $ratingB, $scoreA, $scoreB, new DateInterval('PT30M'));

        $probability = 1.0 / (1.0 + 10 ** (($ratingB - $ratingA) / 400.0));
        $ideal = 50 * (MatchOutcomeEnum::fromScores($scoreA, $scoreB)->score() - $probability);

        if ($ideal !== 0.0 && abs($ideal) < 1.0) {
            $this->assertSame($ideal > 0 ? 1 : -1, $result['change']);
        } else {
            $this->assertLessThanOrEqual(0.5 + 1e-9, abs($result['change'] - $ideal));
        }
    }

    public static function provideIdealDeviationCases(): iterable
    {
        foreach (range(0, 800, 40) as $gap) {
            foreach ([[3, 1], [2, 2], [0, 3]] as [$scoreA, $scoreB]) {
                yield sprintf('%d-point gap, %d:%d', $gap, $scoreA, $scoreB)
                    => [1200 + $gap, 1200, $scoreA, $scoreB];
            }
        }
    }

    /**
     * Player ratings pit the individual against the opposing side's average —
     * which can be fractional. Everything else (K-factor, duration scaling,
     * rounding, one-point minimum) is the shared team rule set.
     */
    #[DataProvider('providePlayerMatches')]
    public function testCalculatePlayerRatingChange(
        int $playerRating,
        float $opponentAverage,
        int $scoreOwn,
        int $scoreOpponent,
        string $duration,
        int $expectedChange,
    ): void {
        $calculator = new EloCalculator(new EloParameters());

        $this->assertSame(
            $expectedChange,
            $calculator->calculatePlayerRatingChange($playerRating, $opponentAverage, $scoreOwn, $scoreOpponent, new DateInterval($duration)),
        );
    }

    public static function providePlayerMatches(): iterable
    {
        yield 'even baseline, player wins' => [1200, 1200.0, 3, 1, 'PT30M', 25];
        yield 'even baseline, player loses' => [1200, 1200.0, 1, 3, 'PT30M', -25];
        yield 'even baseline, draw' => [1200, 1200.0, 2, 2, 'PT30M', 0];
        yield 'fractional opponent average' => [1200, 1250.5, 3, 1, 'PT30M', 29]; // prob 0.4278, raw 28.61 → 29
        yield 'favorite player win gains less' => [1300, 1200.0, 3, 1, 'PT30M', 18]; // raw 17.997 → 18
        yield 'favorite player loss costs more' => [1300, 1200.0, 1, 3, 'PT30M', -32]; // raw -32.003 → -32
        yield 'underdog loss costs less' => [1100, 1200.0, 1, 3, 'PT30M', -18];
        yield 'expected win still gains the minimum point' => [1900, 1200.0, 3, 1, 'PT30M', 1];
        yield 'duration scaling applies to players too' => [1300, 1200.0, 3, 1, 'PT20M', 12]; // 18.0 × 2/3
    }

    public function testDefaultRating(): void
    {
        $this->assertSame(1200, (new EloCalculator(new EloParameters()))->getDefaultRating());
        $this->assertSame(1400, (new EloCalculator(new EloParameters(defaultRating: 1400)))->getDefaultRating());
    }
}
