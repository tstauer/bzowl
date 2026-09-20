<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\MatchTypeEnum;
use PHPUnit\Framework\TestCase;

class MatchTypeEnumTest extends TestCase
{
    public function testOfficialMatchesCountTowardTheRating(): void
    {
        $this->assertTrue(MatchTypeEnum::OFFICIAL->isRated());
    }

    public function testFunMatchesAreConsequenceFree(): void
    {
        $this->assertFalse(MatchTypeEnum::FUN->isRated());
    }

    public function testBackedValuesAreStableStorageIdentifiers(): void
    {
        // These strings land in the database; renaming them is a data migration.
        $this->assertSame('official', MatchTypeEnum::OFFICIAL->value);
        $this->assertSame('fun', MatchTypeEnum::FUN->value);
    }
}
