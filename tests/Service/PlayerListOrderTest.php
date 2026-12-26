<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\UserViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PlayerSortEnum;
use App\Service\UserService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Intl\Countries;

/**
 * Every column of the player list sorts the whole list, over all its pages
 * (design/daylight README "Players: every column sorts").
 *
 * The fixtures' names are random, and none of their players was ever seen, so
 * the test adds players of its own. Each test runs in a transaction that is
 * rolled back on teardown.
 */
final class PlayerListOrderTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private string $localeBefore;

    protected function setUp(): void
    {
        self::bootKernel();
        // Every request sets this locale. Without one, PHP in the container
        // sorts by bytes: "Zoe" before "adam".
        $this->localeBefore = Locale::getDefault();
        Locale::setDefault(self::getContainer()->getParameter('kernel.default_locale'));

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->createPlayers();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
        // Last: the shutdown of the kernel may set the locale as well.
        Locale::setDefault($this->localeBefore);
    }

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
        self::assertGreaterThan(1, count(array_unique($known)), 'This column has something to sort.');
        self::assertSame($known, array_slice($values, 0, count($known)), 'Without a value stands at the end, in both directions.');
        for ($i = 1; $i < count($known); ++$i) {
            $step = $this->compare($known[$i - 1], $known[$i]);
            self::assertLessThanOrEqual(0, $order->isDescending() ? -$step : $step, sprintf('%s before %s', $known[$i - 1], $known[$i]));
        }
    }

    /** Case hardly counts, a full stop comes before digits, and 2 before 10. */
    public function testNamesStandAsPeopleReadThem(): void
    {
        $callsigns = array_map(static fn(UserViewData $player): string => $player->username, $this->allPages(PlayerSortEnum::CALLSIGN_ASC));
        $teams = array_map(static fn(UserViewData $player): ?string => $player->teamName, $this->allPages(PlayerSortEnum::TEAM_ASC));

        self::assertSame(
            ['order-test.hand', 'order-test2', 'order-test10', 'Order-Test28'],
            array_values(array_filter($callsigns, static fn(string $name): bool => stripos($name, 'order-test') === 0)),
        );
        self::assertSame(
            ['Test Order Team', 'TS Order Team'],
            array_values(array_filter($teams, static fn(?string $name): bool => str_ends_with((string) $name, ' Order Team'))),
        );
    }

    #[DataProvider('orders')]
    public function testEveryPlayerIsListedOnce(PlayerSortEnum $order): void
    {
        $ids = array_map(static fn(UserViewData $player): int => $player->id, $this->allPages($order));

        self::assertCount(count($ids), array_unique($ids));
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

    /**
     * Two values for every column, and two players alike: never seen, without
     * a team, and without a country.
     */
    private function createPlayers(): void
    {
        $this->createPlayer('order-test10', '2020-01-01');
        $this->createPlayer('order-test.hand', '2020-01-02');

        $winner = $this->createPlayer('order-test2', '2020-01-03', 'TS Order Team', 'DE', '2026-01-01 12:00');
        $loser = $this->createPlayer('Order-Test28', '2020-01-04', 'Test Order Team', 'FR', '2026-01-02 12:00');

        // Yesterday, so it counts as recent activity.
        $match = new MatchEntity($winner);
        $match->timestamp = new DateTimeImmutable('-1 day');
        foreach ([[$winner, 1225], [$loser, 1175]] as [$player, $rating]) {
            $participation = new MatchParticipationEntity();
            $participation->user = $player;
            $participation->newRating = $rating;
            $result = new MatchResultEntity();
            $result->team = $player->team;
            $result->addParticipation($participation);
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }

    private function createPlayer(
        string $callsign,
        string $joined,
        ?string $teamName = null,
        ?string $country = null,
        ?string $lastLogin = null,
    ): UserEntity {
        $player = new UserEntity();
        $player->username = $callsign;
        $player->createdAt = new DateTimeImmutable($joined);
        $player->country = $country;
        $player->lastLoginAt = $lastLogin === null ? null : new DateTimeImmutable($lastLogin);
        if ($teamName !== null) {
            $player->team = new TeamEntity($player);
            $player->team->name = $teamName;
            $this->entityManager->persist($player->team);
        }
        $this->entityManager->persist($player);

        return $player;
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
            default => self::fail(sprintf('Unknown column "%s".', $column)),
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
