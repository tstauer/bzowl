<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MatchApiV0Settings;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MatchApiV0SettingsTest extends KernelTestCase
{
    public function testTheOldFormatIsOffUntilALeagueSwitchesItOn(): void
    {
        self::assertFalse(self::getContainer()->get(MatchApiV0Settings::class)->enabled);
    }

    /**
     * Outside of /api/ the login of the website would answer, and no token would be asked for.
     */
    public function testAPathOutsideTheApiIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MatchApiV0Settings(enabled: true, path: '/matches/report');
    }
}
