<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Whether a ban runs is worked out from its end and its lifting, against the
 * clock: nothing has to switch it off when it ends.
 */
final class UserBanEntityTest extends TestCase
{
    private const string NOW = '2026-09-27 18:00:00 UTC';

    public function testRunsUntilItsEnd(): void
    {
        $ban = $this->ban(endsAt: '2026-10-26 00:00:00 UTC');

        self::assertTrue($ban->isRunning(new DateTimeImmutable(self::NOW)));
        self::assertTrue($ban->isRunning(new DateTimeImmutable('2026-10-25 23:59:59 UTC')));
        self::assertFalse($ban->isRunning(new DateTimeImmutable('2026-10-26 00:00:00 UTC')));
    }

    public function testWithoutAnEndItRunsUntilLifted(): void
    {
        $ban = $this->ban(endsAt: null);

        self::assertTrue($ban->isRunning(new DateTimeImmutable('2036-01-01 UTC')));
        self::assertNull($ban->endedAt());
    }

    public function testALiftedBanNoLongerRunsAndEndedWhenLifted(): void
    {
        $ban = $this->ban(endsAt: '2026-10-26 00:00:00 UTC');
        $ban->lift(new UserEntity(), new DateTimeImmutable('2026-09-30 12:00:00 UTC'));

        self::assertFalse($ban->isRunning(new DateTimeImmutable('2026-10-01 UTC')));
        self::assertTrue($ban->wasLiftedEarly());
        self::assertEquals(new DateTimeImmutable('2026-09-30 12:00:00 UTC'), $ban->endedAt());
    }

    public function testABanThatRanOutEndedAtItsEnd(): void
    {
        $ban = $this->ban(endsAt: '2026-09-01 00:00:00 UTC');

        self::assertFalse($ban->isRunning(new DateTimeImmutable(self::NOW)));
        self::assertFalse($ban->wasLiftedEarly());
        self::assertEquals(new DateTimeImmutable('2026-09-01 00:00:00 UTC'), $ban->endedAt());
    }

    private function ban(?string $endsAt): UserBanEntity
    {
        return new UserBanEntity(
            new UserEntity(),
            'Left three official matches early.',
            new UserEntity(),
            new DateTimeImmutable('2026-09-27 17:00:00 UTC'),
            $endsAt === null ? null : new DateTimeImmutable($endsAt),
        );
    }
}
