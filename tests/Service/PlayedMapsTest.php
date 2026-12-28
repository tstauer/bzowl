<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MapRules;
use App\Service\PlayedMaps;
use PHPUnit\Framework\TestCase;

/** The maps of the league's matches, to choose from (docs/domain/matches.md). */
final class PlayedMapsTest extends TestCase
{
    public function testEachMapStandsThereOnceByTheAlphabet(): void
    {
        $maps = $this->maps(['pillbox', 'HiX', 'hix', 'hix-2026', '2026', '0'], ['hix-2026' => 'hix']);

        self::assertSame(['0', '2026', 'hix', 'pillbox'], array_values($maps->names()));
    }

    public function testAMapIsFoundUnderEveryNameItWasReportedWith(): void
    {
        $maps = $this->maps(['HiX', 'hix', 'hix-2026', 'pillbox', '2026'], ['hix-2026' => 'hix']);

        foreach (['hix', 'HIX', 'hix-2026'] as $asked) {
            self::assertSame(['HiX', 'hix', 'hix-2026'], $maps->reportedAs($asked), $asked);
        }
        self::assertSame(['2026'], $maps->reportedAs('2026'));
    }

    public function testAnAskedMapIsWrittenAsInTheList(): void
    {
        $maps = $this->maps(['HiX'], ['hix-2026' => 'hix', 'old' => 'Never Played']);

        self::assertSame('HiX', $maps->spelling('hix'));
        self::assertSame('HiX', $maps->spelling(' hix-2026 '));
        self::assertSame('Never Played', $maps->spelling('old'));
        self::assertSame('foo', $maps->spelling('foo'));
        self::assertSame('', $maps->spelling('  '));
    }

    /** A database can take two spellings for one and name the other; it finds the matches by either. */
    public function testAnUnknownMapIsAskedForByItsOwnName(): void
    {
        self::assertSame(['ё'], $this->maps(['е'])->reportedAs('ё'));
    }

    /** Two referees at the same moment can lead two maps to each other. */
    public function testInACircleEachMapOfTheListFindsItsMatches(): void
    {
        $maps = $this->maps(['a', 'a2', 'b'], ['a' => 'b', 'b' => 'a']);

        self::assertSame(['a', 'a2', 'b'], array_values($maps->names()));
        self::assertSame(['a', 'b'], [$maps->spelling('a'), $maps->spelling('b')]);
        self::assertSame([['b'], ['a']], [$maps->reportedAs('a'), $maps->reportedAs('b')]);
    }

    /**
     * @param list<string> $reported
     * @param array<array-key, string> $rules
     */
    private function maps(array $reported, array $rules = []): PlayedMaps
    {
        return PlayedMaps::of($reported, MapRules::of($rules));
    }
}
