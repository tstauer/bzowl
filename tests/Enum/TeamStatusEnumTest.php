<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\TeamStatusEnum;
use PHPUnit\Framework\TestCase;

final class TeamStatusEnumTest extends TestCase
{
    public function testItNamesTheThreeStatesATeamCanHave(): void
    {
        // The team list builds its tab labels and links from these values.
        self::assertSame(
            ['active', 'inactive', 'deactivated'],
            array_map(static fn (TeamStatusEnum $status): string => $status->value, TeamStatusEnum::cases()),
        );
    }
}
