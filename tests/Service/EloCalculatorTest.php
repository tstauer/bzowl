<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\EloCalculator;
use App\Service\EloParameters;
use DateInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EloCalculatorTest extends TestCase
{
    /**
     * Rounding rule under test: any non-zero expectation gap moves the rating by
     * at least one point; everything else is truncated toward zero (-3.7 becomes
     * -3, 48.1 becomes 48). The duration factor is applied to the raw change
     * before rounding.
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
        yield '20-minute match counts two thirds' => [1200, 1200, 3, 1, 'PT20M', 16, 1216, 1184];
        yield 'expected win still gains the minimum point' => [1900, 1200, 3, 1, 'PT30M', 1, 1901, 1199];
        yield 'fractional loss truncates toward zero' => [1200, 1639, 0, 3, 'PT30M', -3, 1197, 1642];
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
        yield 'longer match scores proportionally more' => [new EloParameters(), 'PT45M', 37]; // 25 × 45/30 = 37.5 → 37
        yield 'one-hour match doubles' => [new EloParameters(), 'PT1H', 50]; // 25 × 2.0
        yield 'short match scores proportionally less' => [new EloParameters(), 'PT10M', 8]; // 25 × 10/30 ≈ 8.33 → 8
        yield 'zero-length match scores nothing' => [new EloParameters(), 'PT0M', 0];
        yield 'custom full-score duration' => [new EloParameters(fullScoreDurationMinutes: 60), 'PT30M', 12]; // 25 × 0.5 = 12.5 → 12
        yield 'custom K-factor' => [new EloParameters(kFactor: 25), 'PT30M', 12]; // 12.5 → 12
    }

    public function testDefaultRating(): void
    {
        $this->assertSame(1200, (new EloCalculator(new EloParameters()))->getDefaultRating());
        $this->assertSame(1400, (new EloCalculator(new EloParameters(defaultRating: 1400)))->getDefaultRating());
    }
}
