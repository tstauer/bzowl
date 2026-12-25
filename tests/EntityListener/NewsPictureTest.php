<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\NewsEntity;
use App\EntityListener\NewsEntityListener;
use Parsedown;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * News show no pictures, as descriptions do not; saving removes every one,
 * from this website or another, and keeps the text and links around it (the
 * user, 2026-11-28; docs/design/daylight.md "Pictures from other sites").
 * A long entry is kept whole. Uses the configured app.news_content sanitizer.
 */
final class NewsPictureTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pictures(): iterable
    {
        yield 'another website' => ['![The cup final](https://i.imgur.example/final.png)'];
        yield 'another website without a scheme' => ['![The cup final](//i.imgur.example/final.png)'];
        yield 'plain http' => ['![The cup final](http://i.imgur.example/final.png)'];
        yield 'this website' => ['![The cup final](/uploads/news/final.png)'];
        yield 'written into the text' => ['![The cup final](data:image/png;base64,iVBORw0KGgo=)'];
        yield 'as HTML' => ['<img src="/uploads/news/final.png" alt="The cup final">'];
    }

    #[DataProvider('pictures')]
    public function testSavingRemovesThePictureAndKeepsTheText(string $picture): void
    {
        $news = new NewsEntity();
        $news->rawContent = "Treutel-Olson won the summer cup.\n\n" . $picture
            . "\n\nThe [results](https://bzowl.example/matches) are online.";

        $this->listener()->prePersist($news);

        self::assertStringNotContainsStringIgnoringCase('<img', $news->content);
        self::assertStringNotContainsString('final', $news->content);
        self::assertStringContainsString('<p>Treutel-Olson won the summer cup.</p>', $news->content);
        self::assertStringContainsString('<a href="https://bzowl.example/matches">results</a>', $news->content);
    }

    /** The sanitizer cuts a text after 20,000 bytes unless told otherwise. */
    public function testALongEntryKeepsItsLastLine(): void
    {
        $news = new NewsEntity();
        $news->rawContent = str_repeat("Treutel-Olson won the summer cup.\n\n", 1000) . 'The last line.';

        $this->listener()->prePersist($news);

        self::assertStringEndsWith('<p>The last line.</p>', $news->content);
    }

    private function listener(): NewsEntityListener
    {
        $container = static::getContainer();

        return new NewsEntityListener(
            $container->get(Parsedown::class),
            $container->get('html_sanitizer.sanitizer.app.news_content'),
        );
    }
}
