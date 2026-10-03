<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\EloParameters;
use DateInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EloParametersTest extends TestCase
{
    /**
     * Duration scaling is proportional and deliberately uncapped (product decision
     * 2026-09): longer matches score more, and even a very short match keeps a
     * non-zero factor so the teams see that it counted.
     */
    #[DataProvider('provideDurations')]
    public function testDurationFactor(string $duration, float $expected): void
    {
        $parameters = new EloParameters();

        $this->assertEqualsWithDelta($expected, $parameters->durationFactor(new DateInterval($duration)), 0.0001);
    }

    public static function provideDurations(): iterable
    {
        yield 'full-length match scores 100 percent' => ['PT30M', 1.0];
        yield '20 minutes earn two thirds' => ['PT20M', 2 / 3];
        yield '15 minutes earn half' => ['PT15M', 0.5];
        yield 'longer matches score proportionally more' => ['PT45M', 1.5];
        yield 'one hour doubles' => ['PT1H', 2.0];
        yield '90 minutes triple' => ['PT1H30M', 3.0];
        yield '90 minutes given as minutes only triple' => ['PT90M', 3.0];
        yield 'seconds count as part of a minute' => ['PT30M30S', 30.5 / 30];
        yield 'a whole day counts in full' => ['P1D', 48.0];
        yield 'zero-length match scores nothing' => ['PT0M', 0.0];
    }

    public function testDurationFactorRespectsCustomFullScoreDuration(): void
    {
        $parameters = new EloParameters(fullScoreDurationMinutes: 60);

        $this->assertEqualsWithDelta(0.5, $parameters->durationFactor(new DateInterval('PT30M')), 0.0001);
        $this->assertEqualsWithDelta(1.0, $parameters->durationFactor(new DateInterval('PT1H')), 0.0001);
    }

    public function testDefaultsFollowTheLeagueHeritage(): void
    {
        $parameters = new EloParameters();

        $this->assertSame(1200, $parameters->defaultRating);
        $this->assertSame(50, $parameters->kFactor);
        $this->assertSame(400.0, $parameters->ratingDivisor);
        $this->assertSame(30, $parameters->fullScoreDurationMinutes);
    }
}
