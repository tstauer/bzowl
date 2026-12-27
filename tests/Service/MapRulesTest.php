<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MapRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which map a name counts as. */
final class MapRulesTest extends TestCase
{
    /** @param array<array-key, string> $rules alias => name */
    #[DataProvider('names')]
    public function testANameCountsAsTheMapItsRuleLeadsTo(array $rules, string $name, string $map): void
    {
        self::assertSame($map, MapRules::of($rules)->resolve($name));
    }

    /** @return iterable<string, array{array<array-key, string>, string, string}> */
    public static function names(): iterable
    {
        yield 'no rule' => [[], 'hix', 'hix'];
        yield 'a rule' => [['hix-2026' => 'hix'], 'hix-2026', 'hix'];
        yield 'whatever the case' => [['HiX-2026' => 'hix'], 'hix-2026', 'hix'];
        yield 'a name of digits' => [['2026' => 'hix'], '2026', 'hix'];
        yield 'rules in a row' => [['hix-2026' => 'hix', 'hix' => 'Pillbox'], 'hix-2026', 'Pillbox'];
        yield 'the first rule alone, once the second was taken back' => [['hix-2026' => 'hix'], 'hix-2026', 'hix'];
        // Databases take these two letters for the same.
        yield 'another letter is another map' => [['й' => 'hix'], 'и', 'и'];
    }

    /** Two referees at the same moment can lead two maps to each other. */
    public function testACircleEnds(): void
    {
        $rules = MapRules::of(['hix' => 'Pillbox', 'Pillbox' => 'hix']);

        self::assertSame(['Pillbox', 'hix'], [$rules->resolve('hix'), $rules->resolve('Pillbox')]);
    }
}
