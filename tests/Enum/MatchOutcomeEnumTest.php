<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\MatchOutcomeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MatchOutcomeEnumTest extends TestCase
{
    #[DataProvider('provideScorePairs')]
    public function testFromScores(int $scoreA, int $scoreB, MatchOutcomeEnum $expected): void
    {
        $this->assertSame($expected, MatchOutcomeEnum::fromScores($scoreA, $scoreB));
    }

    public static function provideScorePairs(): iterable
    {
        yield 'higher score wins' => [3, 1, MatchOutcomeEnum::WIN];
        yield 'shutout win' => [3, 0, MatchOutcomeEnum::WIN];
        yield 'negative score still wins' => [-1, -3, MatchOutcomeEnum::WIN];
        yield 'lower score loses' => [1, 3, MatchOutcomeEnum::LOSS];
        yield 'played-out draw' => [2, 2, MatchOutcomeEnum::DRAW];
        yield 'scoreless draw' => [0, 0, MatchOutcomeEnum::DRAW];
        yield 'negative draw' => [-3, -3, MatchOutcomeEnum::DRAW];
    }

    public function testScoreValuesFeedTheEloFormula(): void
    {
        $this->assertSame(1.0, MatchOutcomeEnum::WIN->score());
        $this->assertSame(0.5, MatchOutcomeEnum::DRAW->score());
        $this->assertSame(0.0, MatchOutcomeEnum::LOSS->score());
    }
}
