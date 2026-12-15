<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page links of every list (components/pagination.html.twig, design/daylight
 * README "Page links: numbers on phones, the line in words"): two rows of
 * numbers, phones' and wider screens', only one of them shown; Previous and
 * Next as an arrow and a word. Seen on the match list of the fixtures, 517
 * matches on 11 pages.
 */
final class PaginationLinksPageTest extends WebTestCase
{
    public function testAMiddlePageHasARowForPhonesAndOneForWiderScreens(): void
    {
        $nav = $this->pager('/matches?page=5');

        self::assertSame(['1', '…', '5', '…', '11'], $this->row($nav, 'narrow'));
        self::assertSame(['1', '…', '4', '5', '6', '…', '11'], $this->row($nav, 'wide'));
        self::assertSame(
            ['Page 1', 'Page 5', 'Page 11', 'Page 1', 'Page 4', 'Page 5', 'Page 6', 'Page 11'],
            $nav->filter('.pagination__item a')->each(static fn(Crawler $a): string => (string) $a->attr('aria-label')),
        );
        self::assertSame(['5', '5'], $nav->filter('a[aria-current="page"]')->each(static fn(Crawler $a): string => $a->text()));
        self::assertCount(4, $nav->filter('.pagination__gap[aria-hidden="true"]'));
    }

    public function testPreviousAndNextAreAnArrowAndAWord(): void
    {
        $steps = $this->pager('/matches?page=5')->filter('li.pagination__step');

        self::assertSame(['Previous', 'Next'], $steps->filter('.pagination__word')->each(static fn(Crawler $word): string => $word->text()));
        self::assertSame(['/matches?page=4', '/matches?page=6'], $steps->filter('a')->each(static fn(Crawler $a): string => (string) $a->attr('href')));
        self::assertCount(2, $steps->filter('svg[aria-hidden="true"]'));
    }

    public function testOnTheFirstPagePreviousLeadsNowhere(): void
    {
        $previous = $this->pager('/matches')->filter('li.pagination__step')->first();

        self::assertStringContainsString('pagination__step--off', (string) $previous->attr('class'));
        self::assertCount(0, $previous->filter('a'));
        self::assertSame('true', $previous->filter('.pagination__link')->attr('aria-disabled'));
    }

    private function pager(string $address): Crawler
    {
        $page = static::createClient()->request('GET', $address);
        self::assertResponseIsSuccessful();

        return $page->filter('nav.pagination');
    }

    /** @return list<string> the numbers and gaps of the phones' or the wider screens' row */
    private function row(Crawler $nav, string $where): array
    {
        return $nav->filter('li.pagination__item--' . $where)->each(static fn(Crawler $li): string => trim($li->text()));
    }
}
