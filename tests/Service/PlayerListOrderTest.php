<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\UserViewData;
use App\Enum\PlayerSortEnum;
use App\Service\UserService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Intl\Countries;

/**
 * Every column of the player list sorts the whole list, over all its pages
 * (design/daylight README "Players: every column sorts").
 */
final class PlayerListOrderTest extends KernelTestCase
{
    /** @return iterable<string, array{PlayerSortEnum}> */
    public static function orders(): iterable
    {
        foreach (PlayerSortEnum::cases() as $order) {
            yield $order->value => [$order];
        }
    }

    #[DataProvider('orders')]
    public function testTheOrderHoldsOverAllPages(PlayerSortEnum $order): void
    {
        $players = $this->allPages($order);
        $values = array_map(fn(UserViewData $player): string|int|float|null => $this->value($order->column(), $player), $players);

        $known = array_values(array_filter($values, static fn($value): bool => $value !== null));
        self::assertGreaterThan(1, count(array_unique($known)), 'The fixtures give this column something to sort.');
        self::assertSame($known, array_slice($values, 0, count($known)), 'Without a value stands at the end, in both directions.');
        for ($i = 1; $i < count($known); ++$i) {
            $step = $this->compare($known[$i - 1], $known[$i]);
            self::assertLessThanOrEqual(0, $order->isDescending() ? -$step : $step, sprintf('%s before %s', $known[$i - 1], $known[$i]));
        }
    }

    #[DataProvider('orders')]
    public function testEveryPlayerIsListedOnce(PlayerSortEnum $order): void
    {
        $ids = array_map(static fn(UserViewData $player): int => $player->id, $this->allPages($order));

        self::assertSame(count($ids), count(array_unique($ids)));
        self::assertCount(count($this->allPages(PlayerSortEnum::JOINED_ASC)), $ids);
    }

    public function testEqualValuesGoByCallsign(): void
    {
        // Players never seen are all alike.
        $never = array_values(array_filter(
            $this->allPages(PlayerSortEnum::SEEN_DESC),
            static fn(UserViewData $player): bool => $player->lastSeenAt === null,
        ));

        self::assertGreaterThan(1, count($never));
        for ($i = 1; $i < count($never); ++$i) {
            self::assertLessThanOrEqual(0, $this->compare($never[$i - 1]->username, $never[$i]->username));
        }
    }

    public function testPlayersWithoutATeamStandTogetherFirst(): void
    {
        $teams = array_map(static fn(UserViewData $player): ?string => $player->teamName, $this->allPages(PlayerSortEnum::TEAM_ASC));
        $free = count(array_filter($teams, static fn(?string $team): bool => $team === null));

        self::assertGreaterThan(0, $free);
        self::assertSame(array_fill(0, $free, null), array_slice($teams, 0, $free));
    }

    /** @return list<UserViewData> */
    private function allPages(PlayerSortEnum $order): array
    {
        $service = static::getContainer()->get(UserService::class);
        $players = [];
        for ($page = 1; ($list = $service->getListPage($page, $order)) !== null; ++$page) {
            array_push($players, ...$list->items);
        }

        return $players;
    }

    private function value(string $column, UserViewData $player): string|int|float|null
    {
        return match ($column) {
            'callsign' => $player->username,
            // "" for no team: they come first from A to Z.
            'team' => $player->teamName ?? '',
            'country' => $player->country === null ? null : Countries::getName($player->country, 'en'),
            'rating' => $player->rating,
            'activity' => $player->activity,
            'joined' => $player->createdAt->getTimestamp(),
            'seen' => $player->lastSeenAt?->getTimestamp(),
        };
    }

    private function compare(string|int|float $a, string|int|float $b): int
    {
        if (!is_string($a)) {
            return $a <=> $b;
        }
        $collator = new \Collator('en');
        $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);

        return (int) $collator->compare($a, (string) $b);
    }
}
