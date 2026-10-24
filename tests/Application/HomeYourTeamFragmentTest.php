<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The "Your team" fragment the home page's lazy frame loads
 * (HomeController::yourTeam): the frame contract, the numbers, and the
 * player without a team.
 */
final class HomeYourTeamFragmentTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAnonymousVisitorsAreSentToLogin(): void
    {
        $this->client->request('GET', '/home/your-team');

        $status = $this->client->getResponse()->getStatusCode();
        self::assertTrue(
            $this->client->getResponse()->isRedirect() || $status === 401,
            sprintf('Expected a login redirect or 401, got %d.', $status),
        );
        self::assertStringNotContainsString('data-your-team-id', (string) $this->client->getResponse()->getContent());
    }

    public function testPlayerWithTeamGetsTheFrameWithRecordAndLine(): void
    {
        $this->logInAs('captain1');
        $team = $this->persona('captain1')->team;
        self::assertNotNull($team, 'Fixture: captain1 owns "Captain Team".');

        $crawler = $this->client->request('GET', '/home/your-team');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $frame = $crawler->filter('turbo-frame#home-your-team');
        self::assertCount(1, $frame);
        self::assertSame((string) $team->id, $frame->filter('[data-your-team-id]')->attr('data-your-team-id'));
        self::assertSame('Captain Team', trim($frame->filter('.your-team__name')->text()));

        // The fixture history (DemoDataStory): won 5:3, lost 2:4, won 6:1,
        // then the late 4:2 win against Late Team. All official, two teams.
        $stats = [];
        $frame->filter('.stats__item')->each(static function ($item) use (&$stats): void {
            $stats[trim($item->filter('dt')->text())] = trim($item->filter('dd')->text());
        });
        self::assertSame(['Won' => '3', 'Drawn' => '0', 'Lost' => '1', 'Official matches' => '4'], $stats);

        // The sentence is the line's text alternative; the two SVGs (CSS shows
        // one) would only repeat it to a screen reader.
        $svg = $frame->filter('svg.rline__svg');
        self::assertCount(2, $svg, 'Narrow and wide line, CSS shows one.');
        self::assertSame(['true', 'true'], $svg->each(static fn ($s): string => (string) $s->attr('aria-hidden')));
        self::assertCount(0, $frame->filter('svg.rline__svg[role], svg.rline__svg[aria-labelledby]'));
        self::assertStringContainsString('over 4 rated matches', $frame->filter('.rline__summary')->text());
        self::assertCount(1, $frame->filter('.rline__note'), 'With a line, the note says how to read it.');

        self::assertCount(3, $frame->filter('.ledger tbody tr'));
        self::assertSame('/teams/' . $team->id . '/show', $frame->filter('.your-team__more a')->attr('href'));
    }

    public function testRecordShowsTheNumbersWithoutThePie(): void
    {
        $this->logInAs('captain1');

        $crawler = $this->client->request('GET', '/home/your-team');

        // The rating line is the one chart on the home page; the pie stays on
        // the team page (docs/design/daylight.md, "Home page").
        $frame = $crawler->filter('turbo-frame#home-your-team');
        self::assertCount(0, $frame->filter('[data-controller~="record-pie"], .record, svg.record-pie, .stats__swatch, .stats__share'));
        self::assertCount(4, $frame->filter('.stats__item'));
        self::assertStringContainsString('the ones that move the rating', $frame->filter('.stats__note')->text());
        self::assertCount(2, $frame->filter('svg.rline__svg'));
    }

    public function testPlayerWithoutTeamGetsTheNote(): void
    {
        self::assertNull($this->persona('referee1')->team, 'Fixture: referee1 is in no team.');
        $this->logInAs('referee1');

        $crawler = $this->client->request('GET', '/home/your-team');

        self::assertResponseIsSuccessful();
        $frame = $crawler->filter('turbo-frame#home-your-team');
        self::assertCount(1, $frame);
        self::assertSame('', $frame->filter('[data-your-team-id]')->attr('data-your-team-id'));
        self::assertStringContainsString('You are not in a team yet.', $frame->text());
        self::assertSame('/teams', $frame->filter('a')->attr('href'));
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(UserEntity::class, $user);

        return $user;
    }
}
