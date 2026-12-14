<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\PlayerSearch;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PlayerGroupEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** design/daylight README "Players: the search". */
final class PlayerSearchTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function texts(): iterable
    {
        yield 'nothing' => ['', true];
        yield 'only spaces' => ['  ', true];
        yield 'the callsign' => ['Løkke', true];
        yield 'its middle, in another case' => ['KK', true];
        yield 'without its accents' => ['lokke', true];
        yield 'with spaces around it' => [' lokke ', true];
        yield 'a part of the team' => ['leffler', true];
        yield 'the team without its accent' => ['lodz', true];
        yield 'the BZID' => ['60452', true];
        yield 'a part of the BZID' => ['6045', false];
        yield 'something else' => ['kreuz', false];
        // Characters with a meaning in a database search or a pattern.
        yield 'any character' => ['_', false];
        yield 'a wildcard' => ['l*e', false];
        yield 'a percent sign' => ['%', false];
        // The browser sends UTF-8; anything else is nobody's callsign and must not stop the page.
        yield 'broken text' => ["\xFF", true];
    }

    #[DataProvider('texts')]
    public function testItFindsAPartOfTheCallsignOrTheTeamOrTheWholeBzid(string $text, bool $found): void
    {
        self::assertSame($found, (new PlayerSearch($text))->matches(self::player('Løkke', 'Leffler-Łódź', '60452')));
    }

    public function testWhoToShow(): void
    {
        $member = self::player('Løkke', 'Leffler-Łódź');
        $free = self::player('lokki', null);

        self::assertSame([true, true], self::both(new PlayerSearch('lok'), $member, $free));
        self::assertSame([true, false], self::both(new PlayerSearch('lok', PlayerGroupEnum::ON_TEAM), $member, $free));
        self::assertSame([false, true], self::both(new PlayerSearch('lok', PlayerGroupEnum::WITHOUT_TEAM), $member, $free));
        self::assertSame([false, true], self::both(new PlayerSearch('', PlayerGroupEnum::WITHOUT_TEAM), $member, $free));
        self::assertSame([false, false], self::both(new PlayerSearch('kreuz', PlayerGroupEnum::WITHOUT_TEAM), $member, $free));
    }

    public function testWithoutTextAndForAllItIsTheWholeList(): void
    {
        self::assertFalse((new PlayerSearch())->isActive());
        self::assertFalse((new PlayerSearch(' '))->isActive());
        self::assertTrue((new PlayerSearch('k'))->isActive());
        // "0" is a text too.
        self::assertTrue((new PlayerSearch('0'))->isActive());
        self::assertTrue((new PlayerSearch('', PlayerGroupEnum::ON_TEAM))->isActive());
    }

    public function testLinksCarryOnlyWhatWasAsked(): void
    {
        self::assertSame([], (new PlayerSearch())->parameters());
        self::assertSame(['q' => 'k'], (new PlayerSearch(' k '))->parameters());
        self::assertSame(['q' => 'k', 'show' => 'without'], (new PlayerSearch('k', PlayerGroupEnum::WITHOUT_TEAM))->parameters());
    }

    /** @return array{bool, bool} */
    private static function both(PlayerSearch $search, UserEntity $first, UserEntity $second): array
    {
        return [$search->matches($first), $search->matches($second)];
    }

    private static function player(string $callsign, ?string $team, ?string $bzid = null): UserEntity
    {
        $player = new UserEntity();
        $player->username = $callsign;
        $player->bzbbId = $bzid;
        if ($team !== null) {
            $player->team = new TeamEntity();
            $player->team->name = $team;
        }

        return $player;
    }
}
