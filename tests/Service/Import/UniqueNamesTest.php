<?php

declare(strict_types=1);

namespace App\Tests\Service\Import;

use App\Service\Import\UniqueNames;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class UniqueNamesTest extends TestCase
{
    /** MySQL takes each of these pairs for one name; the tests on SQLite would not notice. */
    #[TestWith(['Anna', 'ANNA'])]
    #[TestWith(['Rene', 'René'])]
    #[TestWith(['trail', 'trail '])]
    #[TestWith(['Grosse S', 'GROSSE ß'], 'one s, not two')]
    #[TestWith(['Елка', 'ёлка'])]
    #[TestWith(['Йод', 'йод'])]
    #[TestWith(['Νικος', 'ΝΊΚΟΣ'])]
    #[TestWith(['Max 😀', 'Max 😎'])]
    public function testTheSecondOfTwoEqualNamesGetsItsNumber(string $first, string $second): void
    {
        $names = new UniqueNames(50);

        self::assertSame($first, $names->take($first, 1));
        self::assertSame($second . '_2', $names->take($second, 2));
    }

    #[TestWith(['strasse', 'straße'])]
    #[TestWith(['中村', '中島'])]
    public function testDifferentNamesStay(string $first, string $second): void
    {
        $names = new UniqueNames(50);
        $names->take($first, 1);

        self::assertSame($second, $names->take($second, 2));
    }
}
