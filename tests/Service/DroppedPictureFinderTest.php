<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\DroppedPictureFinder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** The previews name the pictures that saving removes. */
final class DroppedPictureFinderTest extends KernelTestCase
{
    public function testItNamesEveryPicture(): void
    {
        $finder = static::getContainer()->get(DroppedPictureFinder::class);

        self::assertSame([], $finder->find(''));
        self::assertSame([], $finder->find('**Summer** cup, see `![code](x)`'));
        self::assertSame([
            ['name' => 'Ünser & crest', 'host' => 'i.imgur.example'],
            ['name' => '', 'host' => 'other.example'],
            ['name' => 'Ours', 'host' => ''],
        ], $finder->find("![Ünser & crest](https://i.imgur.example/a.png)\n\n<img src=\"http://other.example:8080/b.png\">\n\n![Ours](/uploads/c.png)"));
    }
}
