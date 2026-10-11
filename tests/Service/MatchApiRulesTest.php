<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MatchApiRules;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class MatchApiRulesTest extends TestCase
{
    private const string ENDED = '2026-10-01 18:30:00 UTC';

    public function testReportMoreThanSevenDaysAfterTheMatchIsTooOld(): void
    {
        self::assertTrue(new MatchApiRules()->isTooOld(self::ended(), self::ended('+7 days +1 second')));
    }

    public function testReportExactlySevenDaysAfterTheMatchIsNotTooOld(): void
    {
        self::assertFalse(new MatchApiRules()->isTooOld(self::ended(), self::ended('+7 days')));
    }

    public function testReportMoreThanOneDayAfterTheMatchIsLate(): void
    {
        self::assertTrue(new MatchApiRules()->isLate(self::ended(), self::ended('+1 day +1 second')));
    }

    public function testReportExactlyOneDayAfterTheMatchIsNotLate(): void
    {
        self::assertFalse(new MatchApiRules()->isLate(self::ended(), self::ended('+1 day')));
    }

    public function testReportRightAfterTheMatchIsNeitherLateNorTooOld(): void
    {
        $rules = new MatchApiRules();

        self::assertFalse($rules->isLate(self::ended(), self::ended('+2 seconds')));
        self::assertFalse($rules->isTooOld(self::ended(), self::ended('+2 seconds')));
    }

    public function testLeagueCanSetBothLimits(): void
    {
        $rules = new MatchApiRules(lateReportSeconds: 3600, maxReportAgeSeconds: 7200);

        self::assertTrue($rules->isLate(self::ended(), self::ended('+61 minutes')));
        self::assertTrue($rules->isTooOld(self::ended(), self::ended('+121 minutes')));
    }

    public function testGameServerIsToldWhenAReportIsTooOldToSend(): void
    {
        self::assertSame(604800, new MatchApiRules()->toArray()['max_report_age_seconds']);
    }

    private static function ended(string $later = '+0 seconds'): DateTimeImmutable
    {
        return new DateTimeImmutable(self::ENDED)->modify($later);
    }
}
