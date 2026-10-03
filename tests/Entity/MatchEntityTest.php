<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\MatchEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Who entered a match, and when, is set once and never changes. A match entered
 * weeks after it was played rewrites later ratings, so the entry must stay
 * visible even after someone edits the match.
 */
final class MatchEntityTest extends TestCase
{
    public function testRecordsWhoEnteredTheMatchAndWhenInUtc(): void
    {
        $referee = new UserEntity();

        $before = new DateTimeImmutable();
        $match = new MatchEntity($referee);
        $after = new DateTimeImmutable();

        $this->assertSame($referee, $match->createdBy);
        $this->assertNotNull($match->createdAt);
        $this->assertSame('UTC', $match->createdAt->getTimezone()->getName());
        $this->assertGreaterThanOrEqual($before, $match->createdAt);
        $this->assertLessThanOrEqual($after, $match->createdAt);
    }

    public function testKeepsAGivenEntryTime(): void
    {
        // Fixtures enter matches with a historical time.
        $enteredAt = new DateTimeImmutable('2026-09-27 19:41:00');

        $match = new MatchEntity(new UserEntity(), $enteredAt);

        $this->assertSame($enteredAt, $match->createdAt);
    }

    public function testEntryTimeIsAlwaysKnown(): void
    {
        // Legacy matches never recorded one; a migration gave them the end of the match.
        $property = new ReflectionProperty(MatchEntity::class, 'createdAt');

        $this->assertFalse($property->getType()?->allowsNull(), 'createdAt must not accept null');
        $this->assertFalse($property->getAttributes(ORM\Column::class)[0]->newInstance()->nullable, 'created_at must be NOT NULL');
    }

    public function testEntryCannotBeChangedAfterwards(): void
    {
        foreach (['createdBy', 'createdAt'] as $property) {
            $this->assertTrue(
                (new ReflectionProperty(MatchEntity::class, $property))->isReadOnly(),
                $property . ' must be readonly',
            );
        }
    }
}
