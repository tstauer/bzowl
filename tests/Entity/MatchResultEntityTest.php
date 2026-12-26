<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use PHPUnit\Framework\TestCase;

final class MatchResultEntityTest extends TestCase
{
    public function testASideWithATeamIsNamedAfterItsTeam(): void
    {
        $result = new MatchResultEntity();
        $result->team = new TeamEntity(null);
        $result->team->name = 'the Rusty Kettles';
        $result->teamColor = 'red';

        self::assertSame('the Rusty Kettles', $result->sideName());
    }

    /** docs/domain/matches.md "Sides without a team". */
    public function testASideWithoutATeamIsNamedAfterItsColour(): void
    {
        $result = new MatchResultEntity();
        $result->teamColor = 'red';

        self::assertSame('Red', $result->sideName());
    }

    public function testAnOldColourKeepsItsOwnWords(): void
    {
        $result = new MatchResultEntity();
        $result->teamColor = 'éclair & Co';

        self::assertSame('Éclair & Co', $result->sideName());
    }
}
