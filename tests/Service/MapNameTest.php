<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MapName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MapNameTest extends TestCase
{
    #[DataProvider('names')]
    public function testAMapHasOneNameHoweverItIsWritten(?string $written, ?string $name): void
    {
        self::assertSame($name, MapName::clean($written));
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function names(): iterable
    {
        yield 'a plain name' => ['hix', 'hix'];
        yield 'the case is kept' => ['HiX', 'HiX'];
        yield 'the file of a world' => ['maps/league/hix.bzw', 'hix'];
        yield 'a path on Windows' => ['C:\maps\hix.conf', 'hix'];
        yield 'an ending in capitals' => ['hix.BZW', 'hix'];
        yield 'another dot stays' => ['Two Castles v1.2', 'Two Castles v1.2'];
        yield 'spaces around it' => ["  hix\t", 'hix'];
        yield 'a no-break space around it' => ["\u{A0}hix\u{A0}", 'hix'];
        yield 'spaces within' => ['Two   Castles', 'Two Castles'];
        yield 'a space before the ending' => ['hix .bzw', 'hix'];
        yield 'only spaces' => ['  ', null];
        yield 'only a folder' => ['maps/', null];
        yield 'only an ending' => ['.bzw', null];
        yield 'nothing' => ['', null];
        yield 'no map' => [null, null];
    }
}
