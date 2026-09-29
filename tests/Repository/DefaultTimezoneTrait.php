<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use PHPUnit\Framework\Attributes\After;

/**
 * Runs a test with a non-UTC PHP default timezone, as a server configured for
 * local time would. Date columns store UTC instants, so results must not depend
 * on it. The original default is restored after each test.
 */
trait DefaultTimezoneTrait
{
    // UTC+14 without DST: any wall-clock mix-up is off by half a day.
    private const FAR_FROM_UTC = 'Pacific/Kiritimati';

    private ?string $originalDefaultTimezone = null;

    private function useDefaultTimezone(string $timezone): void
    {
        $this->originalDefaultTimezone ??= date_default_timezone_get();
        date_default_timezone_set($timezone);
    }

    #[After]
    protected function restoreDefaultTimezone(): void
    {
        if ($this->originalDefaultTimezone !== null) {
            date_default_timezone_set($this->originalDefaultTimezone);
            $this->originalDefaultTimezone = null;
        }
    }
}
