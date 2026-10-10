<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\SeasonPeriodEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SeasonPeriodEnumTest extends TestCase
{
    #[DataProvider('provideMonths')]
    public function testEveryMonthBelongsToOneQuarter(int $month, SeasonPeriodEnum $expected): void
    {
        $this->assertSame($expected, SeasonPeriodEnum::fromMonth($month));
    }

    public static function provideMonths(): iterable
    {
        yield 'January' => [1, SeasonPeriodEnum::WINTER];
        yield 'March' => [3, SeasonPeriodEnum::WINTER];
        yield 'April' => [4, SeasonPeriodEnum::SPRING];
        yield 'June' => [6, SeasonPeriodEnum::SPRING];
        yield 'July' => [7, SeasonPeriodEnum::SUMMER];
        yield 'September' => [9, SeasonPeriodEnum::SUMMER];
        yield 'October' => [10, SeasonPeriodEnum::FALL];
        yield 'December' => [12, SeasonPeriodEnum::FALL];
    }

    #[DataProvider('provideInvalidMonths')]
    public function testRejectsMonthsOutsideTheYear(int $month): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SeasonPeriodEnum::fromMonth($month);
    }

    public static function provideInvalidMonths(): iterable
    {
        yield 'zero' => [0];
        yield 'thirteen' => [13];
    }

    public function testFirstMonthOfEachQuarter(): void
    {
        $this->assertSame(1, SeasonPeriodEnum::WINTER->firstMonth());
        $this->assertSame(4, SeasonPeriodEnum::SPRING->firstMonth());
        $this->assertSame(7, SeasonPeriodEnum::SUMMER->firstMonth());
        $this->assertSame(10, SeasonPeriodEnum::FALL->firstMonth());
    }

    public function testBackedValuesAreStableUrlSlugs(): void
    {
        // These strings are part of season URLs; renaming them breaks shared links.
        $this->assertSame('winter', SeasonPeriodEnum::WINTER->value);
        $this->assertSame('spring', SeasonPeriodEnum::SPRING->value);
        $this->assertSame('summer', SeasonPeriodEnum::SUMMER->value);
        $this->assertSame('fall', SeasonPeriodEnum::FALL->value);
    }
}
