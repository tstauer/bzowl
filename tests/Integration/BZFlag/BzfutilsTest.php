<?php

declare(strict_types=1);

namespace App\Tests\Integration\BZFlag;

use App\Integration\BZFlag\Bzfutils;
use PHPUnit\Framework\TestCase;

/**
 * Asking a game server how many players it has. Only what needs no game
 * server is covered here: the address that is asked.
 */
final class BzfutilsTest extends TestCase
{
    /**
     * A port is a number. It was once checked as if it were text, which ended
     * in a type error for every port below 256 but 48 to 57.
     */
    public function testALowPortIsAskedLikeAnyOther(): void
    {
        // Nothing listens on port 1 of this machine, so the answer is an error, at once.
        $answer = (new Bzfutils())->query('127.0.0.1', 1);

        self::assertSame(1, $answer['port']);
        self::assertArrayHasKey('error', $answer);
    }

    public function testWithoutAPortTheUsualOneIsAsked(): void
    {
        $answer = (new Bzfutils())->query('127.0.0.1', null);

        self::assertSame(5154, $answer['port']);
    }
}
