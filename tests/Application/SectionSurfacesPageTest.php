<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The sections of a team's and a player's page: the heading stands on the
 * page, its content on one surface under it (docs/design/daylight.md "Lists
 * and tables are one surface with rows").
 */
final class SectionSurfacesPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function pages(): iterable
    {
        yield 'team' => ['team', ['team-about-title', 'team-stats-title', 'team-roster-title', 'team-matches-title', 'team-rating-title', 'team-opponents-title']];
        yield 'player' => ['player', ['player-stats-title', 'player-matches-title', 'player-rating-title']];
    }

    /** @param list<string> $titles */
    #[DataProvider('pages')]
    public function testHeadingsStandAboveOneSurface(string $page, array $titles): void
    {
        $crawler = $this->client->request('GET', $this->url($page));
        self::assertResponseIsSuccessful();

        $sections = $crawler->filter('main section.page-section');
        self::assertSame($titles, $sections->each(static fn(Crawler $section): string => (string) $section->attr('aria-labelledby')));
        $sections->each(static function (Crawler $section): void {
            $title = (string) $section->attr('aria-labelledby');
            self::assertCount(1, $section->filter('.section-head > h2#' . $title));
            self::assertCount(0, $section->filter('.card h2'), $title . ': the heading stands on the page');
            self::assertGreaterThan(0, $section->filter('.card, .table-wrapper')->count(), $title . ': the content has a surface');
            // The folded list of rated matches belongs to the rating line above it.
            self::assertCount(0, $section->filter('.card .table-wrapper')->reduce(
                static fn(Crawler $table): bool => $table->closest('details') === null,
            ), $title . ': no frame within a frame');
        });
    }

    private function url(string $page): string
    {
        $repository = static::getContainer()->get($page === 'team' ? TeamRepository::class : UserRepository::class);

        return $page === 'team'
            ? sprintf('/teams/%d/show', $repository->findOneBy(['name' => 'League Team'])->id)
            : sprintf('/users/%d/show', $repository->findOneBy(['username' => 'ts'])->id);
    }
}
