<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Integration\BZFlag\Bzfutils;

/**
 * Tests ask no game server: every query gets no answer, as from a server that
 * is down. A test sets the stored answer it needs on the server itself.
 */
final class SilentBzfutils extends Bzfutils
{
    public function query(string $host, ?int $port): array
    {
        return ['host' => $host, 'port' => $port, 'error' => 'tests ask no game server'];
    }
}
