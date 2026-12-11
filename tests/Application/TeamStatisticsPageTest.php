<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Repository\TeamRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The Statistics card on the team page: the record of official two-team
 * matches as numbers with their share, and the pie
 * (templates/components/team_record.html.twig, shared with "Your team").
 */
final class TeamStatisticsPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testStatisticsShowTheFourNumbersAndThePie(): void
    {
        // DemoDataStory: Captain Team won 3 and lost 1, all official, two teams.
        $card = $this->statistics('Captain Team');

        $counts = [];
        $card->filter('.stats__item')->each(static function (Crawler $item) use (&$counts): void {
            $count = $item->filter('.stats__count');
            $counts[trim($item->filter('dt')->text())] = trim(($count->count() > 0 ? $count : $item->filter('dd'))->text());
        });
        self::assertSame(['Won' => '3', 'Drawn' => '0', 'Lost' => '1', 'Official matches' => '4'], $counts);
        self::assertSame(['75%', '0%', '25%'], $card->filter('.stats__share')->each(static fn (Crawler $s): string => trim($s->text())));
        self::assertSame(['won', 'drawn', 'lost'], $card->filter('.stats__item[data-outcome]')->each(static fn (Crawler $i): string => (string) $i->attr('data-outcome')));
        self::assertCount(3, $card->filter('.stats__swatch'), 'A swatch for each outcome, an empty one too.');

        $slices = $card->filter('svg.record-pie circle.record-pie__slice');
        self::assertSame(['won', 'lost'], $slices->each(static fn (Crawler $c): string => (string) $c->attr('data-outcome')));
        self::assertSame(['75 100', '25 100'], $slices->each(static fn (Crawler $c): string => (string) $c->attr('stroke-dasharray')));
        self::assertSame('100', $slices->first()->attr('pathLength'));
        self::assertSame(['0', '270'], $card->filter('svg.record-pie line.record-pie__gap')->each(
            static fn (Crawler $l): string => (string) preg_replace('/^rotate\((\S+) 16 16\)$/', '$1', (string) $l->attr('transform')),
        ));
    }

    public function testOneOutcomeIsAWholeCircleWithoutSeparators(): void
    {
        // DemoDataStory: Win Team A won its one official match.
        $card = $this->statistics('Win Team A');

        $slices = $card->filter('svg.record-pie circle.record-pie__slice');
        self::assertCount(1, $slices);
        self::assertSame('100 0', $slices->attr('stroke-dasharray'));
        self::assertCount(0, $card->filter('svg.record-pie line'));
    }

    public function testNoPieWithoutACountedMatch(): void
    {
        // DemoDataStory: Fun Team A has played fun matches only.
        $card = $this->statistics('Fun Team A');

        self::assertCount(0, $card->filter('.record'));
        self::assertCount(0, $card->filter('svg.record-pie'));
        self::assertCount(0, $card->filter('.stats__swatch'));
        self::assertCount(0, $card->filter('.stats__share'));
        // One sentence instead of four zeros, and the matches that do not count.
        self::assertCount(0, $card->filter('.stats__item'));
        self::assertSame('No official two-team match yet.', trim($card->filter('.team-empty')->text()));
        self::assertStringContainsString('Not counted: ', $card->filter('.stats__note')->text());
    }

    public function testNoStyleAttributeInTheRecord(): void
    {
        $card = $this->statistics('Captain Team');

        self::assertCount(1, $card->filter('.record'));
        self::assertCount(0, $card->filter('[style]'), 'No inline style: the CSP forbids it.');
    }

    private function statistics(string $teamName): Crawler
    {
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => $teamName]);
        self::assertInstanceOf(TeamEntity::class, $team, sprintf('Fixture team "%s".', $teamName));

        $crawler = $this->client->request('GET', '/teams/' . $team->id . '/show');

        self::assertResponseIsSuccessful();
        $card = $crawler->filter('section[aria-labelledby="team-stats-title"]');
        self::assertCount(1, $card);

        return $card;
    }
}
