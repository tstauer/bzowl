<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\TeamMatchSortEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TeamMatchSortEnumTest extends TestCase
{
    /**
     * @return iterable<string, array{TeamMatchSortEnum, string, TeamMatchSortEnum}>
     */
    public static function toggles(): iterable
    {
        yield 'the sorted column turns round' => [TeamMatchSortEnum::NUMBER_DESC, 'no', TeamMatchSortEnum::NUMBER_ASC];
        yield 'and back' => [TeamMatchSortEnum::NUMBER_ASC, 'no', TeamMatchSortEnum::NUMBER_DESC];
        yield 'played turns round too' => [TeamMatchSortEnum::PLAYED_DESC, 'played', TeamMatchSortEnum::PLAYED_ASC];
        yield 'the other column starts newest first' => [TeamMatchSortEnum::NUMBER_ASC, 'played', TeamMatchSortEnum::PLAYED_DESC];
        yield 'from played back to number' => [TeamMatchSortEnum::PLAYED_ASC, 'no', TeamMatchSortEnum::NUMBER_DESC];
    }

    #[DataProvider('toggles')]
    public function testATapAsksForTheOtherDirectionOrNewestFirst(TeamMatchSortEnum $current, string $column, TeamMatchSortEnum $next): void
    {
        self::assertSame($next, $current->toggle($column));
    }

    public function testEachOrderHasItsOwnLineAndAnnouncement(): void
    {
        $lines = array_map(static fn (TeamMatchSortEnum $order): string => $order->line()->getMessage(), TeamMatchSortEnum::cases());
        $leads = array_map(static fn (TeamMatchSortEnum $order): string => $order->lead()->getMessage(), TeamMatchSortEnum::cases());
        $announcements = array_map(static fn (TeamMatchSortEnum $order): string => $order->announcement()->getMessage(), TeamMatchSortEnum::cases());

        self::assertSame(['match.help.sort_number_desc', 'match.help.sort_number_asc', 'match.help.sort_played_desc', 'match.help.sort_played_asc'], $lines);
        self::assertSame(['match.label.sorted_number_desc', 'match.label.sorted_number_asc', 'match.label.sorted_played_desc', 'match.label.sorted_played_asc'], $leads);
        self::assertSame(['match.message.sorted_number_desc', 'match.message.sorted_number_asc', 'match.message.sorted_played_desc', 'match.message.sorted_played_asc'], $announcements);
    }

    public function testBackedValuesAreTheQueryParameter(): void
    {
        // They are in links people share and bookmark.
        self::assertSame(['no-desc', 'no-asc', 'played-desc', 'played-asc'], array_column(TeamMatchSortEnum::cases(), 'value'));
    }
}
