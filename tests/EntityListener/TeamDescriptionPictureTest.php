<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\EntityListener\TeamEntityListener;
use App\Service\TeamDescriptionRenderer;
use Parsedown;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A team description shows no pictures; saving removes every one, from this
 * website or another, and keeps the text around it (the user, 2026-11-26;
 * docs/design/daylight.md "Pictures from other sites"). The team picture is
 * uploaded on its own. Uses the configured app.team_description sanitizer.
 */
final class TeamDescriptionPictureTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pictures(): iterable
    {
        yield 'another website' => ['![Our crest](https://i.imgur.example/crest.png)'];
        yield 'another website without a scheme' => ['![Our crest](//i.imgur.example/crest.png)'];
        yield 'plain http' => ['![Our crest](http://i.imgur.example/crest.png)'];
        yield 'this website' => ['![Our crest](/uploads/avatars/crest.png)'];
        yield 'written into the text' => ['![Our crest](data:image/png;base64,iVBORw0KGgo=)'];
        yield 'as HTML' => ['<img src="/uploads/avatars/crest.png" alt="Our crest">'];
    }

    #[DataProvider('pictures')]
    public function testSavingRemovesThePictureAndKeepsTheText(string $picture): void
    {
        $team = new TeamEntity(new UserEntity());
        $team->rawDescription = "Capture the flag since 2019.\n\n" . $picture . "\n\nWednesdays from 19:00 UTC.";

        $this->listener()->prePersist($team);

        self::assertStringNotContainsStringIgnoringCase('<img', $team->description);
        self::assertStringNotContainsString('crest', $team->description);
        self::assertStringContainsString('<p>Capture the flag since 2019.</p>', $team->description);
        self::assertStringContainsString('<p>Wednesdays from 19:00 UTC.</p>', $team->description);
    }

    private function listener(): TeamEntityListener
    {
        $container = static::getContainer();

        return new TeamEntityListener(new TeamDescriptionRenderer(
            $container->get(Parsedown::class),
            $container->get('html_sanitizer.sanitizer.app.team_description'),
        ));
    }
}
