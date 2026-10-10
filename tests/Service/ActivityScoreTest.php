<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ActivityScore;
use DateInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ActivityScoreTest extends TestCase
{
    #[DataProvider('provideDurations')]
    public function testOnePointPerFifteenMinutesOfMatchTime(string $duration, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, new ActivityScore()->pointsFor(new DateInterval($duration)), 0.0001);
    }

    public static function provideDurations(): iterable
    {
        yield '15 minutes earn 1 point' => ['PT15M', 1.0];
        yield '20 minutes earn 4/3 points' => ['PT20M', 4 / 3];
        yield '30 minutes earn 2 points' => ['PT30M', 2.0];
        yield 'hours count too' => ['PT1H30M', 6.0];
        yield '90 minutes given as minutes only' => ['PT90M', 6.0];
        yield 'an empty match earns nothing' => ['PT0M', 0.0];
    }

    public function testSumsTheMatchesOfOneTeamOrPlayer(): void
    {
        $total = new ActivityScore()->totalFor([new DateInterval('PT15M'), new DateInterval('PT30M'), new DateInterval('PT1H')]);

        $this->assertEqualsWithDelta(7.0, $total, 0.0001);
    }

    public function testNoMatchesMeanNoActivity(): void
    {
        $this->assertSame(0.0, new ActivityScore()->totalFor([]));
    }
}
