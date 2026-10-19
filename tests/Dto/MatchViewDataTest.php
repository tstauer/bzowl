<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\MatchViewData;
use App\Dto\ParticipantViewData;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatchViewDataTest extends TestCase
{
    /** @return iterable<string, array{string, ?int}> */
    public static function provideEntryDelays(): iterable
    {
        // Played 2026-07-04 19:00 UTC for 30 minutes, so it ended at 19:30.
        yield 'right after the match' => ['2026-07-04 21:00', null];
        yield 'exactly seven days after the end' => ['2026-07-11 19:30', null];
        yield 'seven days and a bit' => ['2026-07-12 10:00', null];
        yield 'eight full days' => ['2026-07-12 19:30', 8];
        yield 'eighty-five days' => ['2026-09-27 20:00', 85];
        // A match entered before it ended (a bad clock) is not late.
        yield 'before the end' => ['2026-07-04 19:10', null];
    }

    #[DataProvider('provideEntryDelays')]
    public function testDaysEnteredLateCountsFullDaysAfterTheEnd(string $enteredAt, ?int $expected): void
    {
        $match = new MatchViewData(
            id: 422,
            timestamp: new DateTimeImmutable('2026-07-04 19:00 UTC'),
            duration: new DateInterval('PT30M'),
            matchResults: [],
            createdBy: new ParticipantViewData(1, 'referee1'),
            createdAt: new DateTimeImmutable($enteredAt . ' UTC'),
        );

        self::assertSame($expected, $match->daysEnteredLate());
    }
}
