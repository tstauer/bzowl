<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The two teams for looking at "Your team" and the team page by eye
 * (DemoDataStory): viewer1's team has a full history, viewer2's exactly one
 * rated match.
 */
final class VisualCheckTeamsTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testViewer1SeesAFullHistoryOnTheHomePage(): void
    {
        self::assertSame('Active Team1', $this->persona('viewer1')->team?->name, 'Fixture: viewer1 owns "Active Team1".');
        $frame = $this->yourTeam('viewer1');

        self::assertSame('Active Team1', trim($frame->filter('.your-team__name')->text()));
        // Lost, lost, won, drawn, won, won, lost, won: all official, two teams.
        self::assertSame(['Won' => '4', 'Drawn' => '1', 'Lost' => '3', 'Official matches' => '8'], $this->numbers($frame));

        self::assertCount(2, $frame->filter('svg.rline__svg'), 'Narrow and wide line.');
        self::assertStringContainsString('over 8 rated matches', $frame->filter('.rline__summary')->text());
        // The two opening losses take the line below the start, and the low
        // is not the last point: it carries its own label.
        self::assertCount(2, $frame->filter('.rline__label--down.rline__num'), 'The low is labelled in both sizes.');

        // The fun match is named, not counted.
        self::assertStringContainsString('fun match', $frame->filter('.stats__note')->text());
        self::assertCount(3, $frame->filter('.ledger tbody tr'));
    }

    public function testViewer2SeesTheSentenceWithoutALine(): void
    {
        self::assertSame('Active Team2', $this->persona('viewer2')->team?->name, 'Fixture: viewer2 owns "Active Team2".');
        $frame = $this->yourTeam('viewer2');

        self::assertSame(['Won' => '1', 'Drawn' => '0', 'Lost' => '0', 'Official matches' => '1'], $this->numbers($frame));
        self::assertStringContainsString('One rated match so far', $frame->filter('.rline__summary')->text());
        self::assertCount(0, $frame->filter('svg.rline__svg'), 'One rated match: the sentence alone.');
        self::assertCount(0, $frame->filter('.rline__note'), 'No line, so no note on how to read it.');
        self::assertSame('Rating after each rated match', trim($frame->filter('.rline__title')->text()));
    }

    public function testTeamPagesShowThreeSlicesAndOneWholeCircle(): void
    {
        self::assertCount(3, $this->statistics('Active Team1')->filter('svg.record-pie circle.record-pie__slice'));
        self::assertCount(1, $this->statistics('Active Team2')->filter('svg.record-pie circle.record-pie__slice'));
    }

    public function testBothViewersSeeTimesInOneFixedZone(): void
    {
        // Shots and bug reports stay comparable across fixture reloads.
        self::assertSame('Europe/Berlin', $this->persona('viewer1')->timezone);
        self::assertSame('Europe/Berlin', $this->persona('viewer2')->timezone);
    }

    private function yourTeam(string $username): Crawler
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');

        $crawler = $this->client->request('GET', '/home/your-team');

        self::assertResponseIsSuccessful();
        $frame = $crawler->filter('turbo-frame#home-your-team');
        self::assertCount(1, $frame);

        return $frame;
    }

    /** @return array<string, string> label => count */
    private function numbers(Crawler $frame): array
    {
        $numbers = [];
        $frame->filter('.stats__item')->each(static function (Crawler $item) use (&$numbers): void {
            $count = $item->filter('.stats__count');
            $numbers[trim($item->filter('dt')->text())] = trim(($count->count() > 0 ? $count : $item->filter('dd'))->text());
        });

        return $numbers;
    }

    private function statistics(string $teamName): Crawler
    {
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => $teamName]);
        self::assertInstanceOf(TeamEntity::class, $team, sprintf('Fixture team "%s".', $teamName));

        $crawler = $this->client->request('GET', '/teams/' . $team->id . '/show');

        self::assertResponseIsSuccessful();

        return $crawler->filter('section[aria-labelledby="team-stats-title"]');
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(UserEntity::class, $user, sprintf('Fixture persona "%s".', $username));

        return $user;
    }
}
