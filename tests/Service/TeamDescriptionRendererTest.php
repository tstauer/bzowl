<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\TeamDescriptionRenderer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Saving and the Edit page's preview render a description the same way
 * (TeamEntityListener, TeamController::descriptionPreview).
 */
final class TeamDescriptionRendererTest extends KernelTestCase
{
    public function testOnlyATextWithoutContentRendersNothing(): void
    {
        $renderer = static::getContainer()->get(TeamDescriptionRenderer::class);

        self::assertSame('', $renderer->render(null));
        self::assertSame('', $renderer->render(" \n\t"));
        // "0" is a description too (the listener once dropped it as empty()).
        self::assertSame('<p>0</p>', $renderer->render('0'));
        self::assertSame('<p><strong>Summer</strong> cup </p>', $renderer->render('**Summer** cup <script>alert(1)</script>'));
    }

    public function testItNamesEveryPictureThatRenderingDrops(): void
    {
        $renderer = static::getContainer()->get(TeamDescriptionRenderer::class);

        self::assertSame([], $renderer->droppedPictures(null));
        self::assertSame([], $renderer->droppedPictures('**Summer** cup, see `![code](x)`'));
        self::assertSame([
            ['name' => 'Ünser & crest', 'host' => 'i.imgur.example'],
            ['name' => '', 'host' => 'other.example'],
            ['name' => 'Ours', 'host' => ''],
        ], $renderer->droppedPictures("![Ünser & crest](https://i.imgur.example/a.png)\n\n<img src=\"http://other.example:8080/b.png\">\n\n![Ours](/uploads/c.png)"));
    }
}
