<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\NewsEntity;
use App\EntityListener\NewsEntityListener;
use App\Service\StaticPageRenderer;
use App\Service\TeamDescriptionRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** "|---:|" puts a column of a table to the right, in every text written in Markdown. */
final class MarkdownTableAlignmentTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        yield 'league page' => ['page'];
        yield 'team description' => ['team'];
        yield 'news' => ['news'];
    }

    #[DataProvider('texts')]
    public function testAColumnKeepsTheAlignmentOfItsText(string $kind): void
    {
        $html = $this->render($kind, "| Team | Points | Map | Won |\n|---|---:|:---:|:---|\n| Corwin Ltd | 9 | hix | 4 |");

        self::assertSame(
            '<table><thead><tr><th>Team</th><th align="right">Points</th><th align="center">Map</th><th align="left">Won</th></tr></thead>'
            . '<tbody><tr><td>Corwin Ltd</td><td align="right">9</td><td align="center">hix</td><td align="left">4</td></tr></tbody></table>',
            str_replace("\n", '', $html),
        );
    }

    /** Styles would reach further than a table, such as over the whole page. */
    #[DataProvider('texts')]
    public function testAStyleInATextIsStillRemoved(string $kind): void
    {
        self::assertSame('<div>Hello</div>', trim($this->render($kind, '<div style="text-align: right;">Hello</div>')));
    }

    private function render(string $kind, string $markdown): string
    {
        $container = static::getContainer();
        if ($kind === 'news') {
            $news = new NewsEntity();
            $news->rawContent = $markdown;
            $container->get(NewsEntityListener::class)->prePersist($news);

            return $news->content;
        }

        return $container->get($kind === 'page' ? StaticPageRenderer::class : TeamDescriptionRenderer::class)->render($markdown);
    }
}
