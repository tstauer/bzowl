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

        $svg = $frame->filter('svg.rline__svg');
        self::assertCount(2, $svg, 'Narrow and wide line, CSS shows one.');
        self::assertSame('img', $svg->first()->attr('role'));
        $summaryId = $svg->first()->attr('aria-labelledby');
        self::assertNotEmpty(trim($frame->filter('#' . $summaryId)->text()));
        self::assertStringContainsString('over 4 rated matches', $frame->filter('#' . $summaryId)->text());

        self::assertCount(3, $frame->filter('.ledger tbody tr'));
        self::assertSame('/teams/' . $team->id . '/show', $frame->filter('.your-team__more a')->attr('href'));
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
