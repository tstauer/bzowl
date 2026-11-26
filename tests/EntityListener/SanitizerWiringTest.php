<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\NewsEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\EntityListener\NewsEntityListener;
use App\EntityListener\TeamEntityListener;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Each entity listener gets its own sanitizer from framework.yaml, as
 * Doctrine gets the listener from the container. Autowiring by the
 * argument's name alone passed the default sanitizer, so the settings of
 * app.team_description and app.news_content never applied.
 */
final class SanitizerWiringTest extends KernelTestCase
{
    public function testNewsKeepsALinkToThisWebsite(): void
    {
        $news = new NewsEntity();
        $news->rawContent = 'Read the [rules](/rules).';

        static::getContainer()->get(NewsEntityListener::class)->prePersist($news);

        // app.news_content allows relative links; the default sanitizer drops them.
        self::assertStringContainsString('<a href="/rules">rules</a>', $news->content);
    }

    public function testATeamDescriptionLosesItsPicture(): void
    {
        $team = new TeamEntity(new UserEntity());
        $team->rawDescription = "Since 2019.\n\n![Our crest](https://i.imgur.example/crest.png)";

        static::getContainer()->get(TeamEntityListener::class)->prePersist($team);

        // app.team_description drops every picture; the default sanitizer keeps it.
        self::assertStringNotContainsString('<img', $team->description);
    }
}
