<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\TeamRecordViewData;
use PHPUnit\Framework\TestCase;

/**
 * The slices of the record pie (templates/components/team_record.html.twig):
 * won, drawn, and lost on a circle of length 100, from 12 o'clock.
 */
final class TeamRecordViewDataTest extends TestCase
{
    public function testSlicesShareTheCircleInWonDrawnLostOrder(): void
    {
        $slices = self::record(55, 8, 38)->slices();

        self::assertSame(['won', 'drawn', 'lost'], array_column($slices, 'outcome'));
        self::assertSame([55, 8, 38], array_column($slices, 'count'));
        self::assertSame([0.0, 54.46, 62.38], array_column($slices, 'offset'));
        self::assertSame([54.46, 7.92, 37.62], array_column($slices, 'share'));
    }

    public function testAnOutcomeWithoutMatchesHasNoSlice(): void
    {
        $slices = self::record(3, 0, 1)->slices();

        self::assertSame(['won', 'lost'], array_column($slices, 'outcome'));
        self::assertSame([0.0, 75.0], array_column($slices, 'offset'));
        self::assertSame([75.0, 25.0], array_column($slices, 'share'));
    }

    public function testTheLastSliceEndsAtExactlyOneHundred(): void
    {
        $slices = self::record(1, 1, 1)->slices();

        // The ends sit at 33.33, 66.67, and 100, so the rounding goes to
        // whichever slice crosses it, here the middle one.
        self::assertSame([0.0, 33.33, 66.67], array_column($slices, 'offset'));
        self::assertSame([33.33, 33.34, 33.33], array_column($slices, 'share'));
        $last = $slices[2];
        self::assertEqualsWithDelta(100.0, $last['offset'] + $last['share'], 0.001);
    }

    public function testTheGapAfterEachDashKeepsThePatternFromWrapping(): void
    {
        // A gap of 100 never reaches round to 12 o'clock again; a whole
        // circle has none, so no seam shows where it starts.
        self::assertSame([100, 100], array_column(self::record(3, 0, 1)->slices(), 'gap'));
        self::assertSame([0], array_column(self::record(1, 0, 0)->slices(), 'gap'));
    }

    public function testEachSliceStartsAtAnAngleForItsSeparatorLine(): void
    {
        self::assertSame([0.0, 196.06, 224.57], array_column(self::record(55, 8, 38)->slices(), 'angle'));
    }

    public function testOneOutcomeOnlyIsTheWholeCircle(): void
    {
        $slices = self::record(0, 2, 0)->slices();

        self::assertCount(1, $slices);
        self::assertSame('drawn', $slices[0]['outcome']);
        self::assertSame(0.0, $slices[0]['offset']);
        self::assertSame(100.0, $slices[0]['share']);
    }

    public function testEachOutcomeHasItsFractionOfTheCountedMatches(): void
    {
        $record = self::record(55, 8, 38);

        self::assertEqualsWithDelta(55 / 101, $record->fraction('won'), 1e-9);
        self::assertEqualsWithDelta(8 / 101, $record->fraction('drawn'), 1e-9);
        self::assertEqualsWithDelta(38 / 101, $record->fraction('lost'), 1e-9);
        self::assertSame(0.0, self::record(3, 0, 1)->fraction('drawn'));
    }

    public function testNothingCountedHasNoSlicesAndNoFractions(): void
    {
        $record = self::record(0, 0, 0);

        self::assertSame([], $record->slices());
        self::assertSame(0.0, $record->fraction('won'));
    }

    private static function record(int $won, int $drawn, int $lost): TeamRecordViewData
    {
        return new TeamRecordViewData($won, $drawn, $lost, [], 0);
    }
}
