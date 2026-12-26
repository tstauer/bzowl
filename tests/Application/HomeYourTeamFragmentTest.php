<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The "Your team" fragment the home page's frame loads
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

        // One SVG per size (CSS shows one); the sentence is the line's text
        // alternative, so the SVGs would only repeat it to a screen reader.
        $svg = $frame->filter('svg.rline__svg');
        self::assertSame(['240', '320', '480', '640'], $svg->each(static fn ($s): string => (string) $s->attr('width')));
        self::assertSame(
            ['rline__plot rline__plot--s240', 'rline__plot rline__plot--s320', 'rline__plot rline__plot--s480', 'rline__plot rline__plot--s640'],
            $frame->filter('.rline__plot')->each(static fn ($p): string => (string) $p->attr('class')),
        );
        self::assertSame(['true', 'true', 'true', 'true'], $svg->each(static fn ($s): string => (string) $s->attr('aria-hidden')));
        self::assertCount(0, $frame->filter('svg.rline__svg[role], svg.rline__svg[aria-labelledby]'));
        self::assertStringContainsString('over 4 rated matches', $frame->filter('.rline__summary')->text());
        // No dates under the line: the note names the span, in the viewer's zone (time_tag).
        self::assertCount(0, $frame->filter('.rline__dates'));
        self::assertMatchesRegularExpression('/^one step per match, in played order, \d+ \w+ \d{4} to \d+ \w+ \d{4}$/', trim((string) preg_replace('/\s+/', ' ', $frame->filter('.rline__note')->text())));
        self::assertCount(2, $frame->filter('.rline__note time'));
        // "1200 / start" left of the line, right-aligned to it.
        $start = $frame->filter('.rline__plot--s640 .rline__label--start');
        self::assertSame(['1200', 'start'], $start->each(static fn ($t): string => trim($t->text())));
        self::assertSame(['end', 'end'], $start->each(static fn ($t): string => (string) $t->attr('text-anchor')));
        // The change is in the sentence only: beside the last point it read as
        // the last match's (README "Rating line: the change in the sentence only").
        self::assertCount(0, $frame->filter('.rline__label--diff'));
        self::assertMatchesRegularExpression('/^\d+ now$/', trim($frame->filter('.rline__plot--s640 .rline__label:not(.rline__label--start):not(.rline__label--down)')->text()));
        self::assertCount(1, $frame->filter('.rline__note'), 'With a line, the note says how to read it.');

        // A tooltip per rated match, in played order: one plain text each, the
        // same for every viewer (README "Rating line: a tooltip per match").
        $figure = $frame->filter('figure.rline');
        self::assertSame('rating-line-tips', $figure->attr('data-controller'));
        $tips = json_decode((string) $figure->attr('data-tips'), true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(4, $tips, 'one per rated match');
        foreach ($tips as $tip) {
            self::assertMatchesRegularExpression('/^#\d+ · (Won|Lost|Drawn) \d+:\d+ (against|with) [^<>]+ · [+−±]\d+, now \d+$/u', $tip);
        }
        self::assertCount(1, array_filter($tips, static fn (string $tip): bool => str_contains($tip, 'Won 4:2 against Late Team')));
        // Played order: the last step ends at the rating the sentence calls "now".
        self::assertMatchesRegularExpression('/ to (\d+) now /', $frame->filter('.rline__summary')->text());
        preg_match('/ to (\d+) now /', $frame->filter('.rline__summary')->text(), $now);
        self::assertStringEndsWith('now ' . $now[1], $tips[3]);

        self::assertCount(3, $frame->filter('.ledger tbody tr'));
        self::assertSame('/teams/' . $team->id . '/show', $frame->filter('.your-team__more a')->attr('href'));
    }

    /** Phones and tablets show this instead of the numbers, the line and the table (CSS; tests/e2e/home.spec.ts). */
    public function testTheShortBlockHasTheRecordTheLastMatchAndTheWayToTheRest(): void
    {
        $this->logInAs('captain1');
        $team = $this->persona('captain1')->team;
        self::assertNotNull($team, 'Fixture: captain1 owns "Captain Team".');

        $crawler = $this->client->request('GET', '/home/your-team');
        $summary = $crawler->filter('.your-team__summary');
        // The change depends on the ratings of the demo league; the table has it too.
        $change = trim($crawler->filter('.ledger tbody .ledger__change')->first()->text());
        self::assertMatchesRegularExpression('/^\+\d+$/', $change);

        self::assertSame(
            ['3 won · 0 drawn · 1 lost', 'Last match: won 6:1, ' . $change],
            $summary->filter('.your-team__line')->each(static fn ($line): string => trim((string) preg_replace('/\s+/', ' ', $line->text()))),
        );
        self::assertCount(1, $summary->filter('.rating-cell--up'), 'the arrow and colour of the table');
        $link = $summary->filter('.your-team__history a');
        self::assertSame('Rating history and matches', $link->text());
        self::assertSame(sprintf('/teams/%d/show', $team->id), $link->attr('href'));
        // Everything else is in the part wide screens show.
        self::assertCount(0, $crawler->filter('.your-team > :not(.your-team__head):not(.your-team__summary):not(.your-team__details)'));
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
        self::assertCount(4, $frame->filter('svg.rline__svg'));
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

    /**
     * A player can still end up on a deactivated team (a join in the moment
     * of deactivating, older data). Its page answers "not found", so the box
     * says what happened and offers the one way out: leaving. The name in the
     * sentence is bold, and still escaped.
     */
    /** A team without a match in the last 45 days is not ranked (design/daylight "Teams: Active and Inactive tabs"). */
    public function testPlayerOnAnInactiveTeamSeesNotRanked(): void
    {
        $this->client->disableReboot();
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->beginTransaction();
        try {
            $player = new UserEntity();
            $player->username = 'paused-member-' . bin2hex(random_bytes(4));
            $team = new TeamEntity();
            $team->name = 'Paused ' . bin2hex(random_bytes(4));
            $team->created = new \DateTimeImmutable('2004-11-20');
            $player->team = $team;
            $team->members->add($player);
            $entityManager->persist($player);
            $entityManager->persist($team);
            $entityManager->flush();
            $this->logInAs($player->username);

            $crawler = $this->client->request('GET', '/home/your-team');

            self::assertSame('not ranked', trim($crawler->filter('.your-team__rank')->text()));
            // No match yet: a sentence instead of zeros, and no last match.
            self::assertSame(['No official two-team match yet.'], $crawler->filter('.your-team__line')->each(static fn ($line): string => trim($line->text())));
        } finally {
            $entityManager->rollback();
        }
    }

    public function testPlayerOnADeactivatedTeamGetsTheWayOut(): void
    {
        $this->client->disableReboot();
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->beginTransaction();
        try {
            $player = new UserEntity();
            $player->username = 'deactivated-member-' . bin2hex(random_bytes(4));
            $team = new TeamEntity();
            $team->name = 'Gone <i>' . bin2hex(random_bytes(4));
            $team->isDeactivated = true;
            $player->team = $team;
            $team->members->add($player);
            $entityManager->persist($player);
            $entityManager->persist($team);
            $entityManager->flush();
            $this->logInAs($player->username);

            $crawler = $this->client->request('GET', '/home/your-team');

            self::assertResponseIsSuccessful();
            self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
            $frame = $crawler->filter('turbo-frame#home-your-team');
            self::assertCount(1, $frame->filter('.your-team--deactivated'));
            self::assertSame('', $frame->filter('[data-your-team-id]')->attr('data-your-team-id'), 'no row in Latest results is marked as yours');
            // Its page stays readable, so the name is a link (design/daylight "Names are links").
            $name = $frame->filter('.your-team__none a');
            self::assertSame($team->name, $name->text());
            self::assertSame(sprintf('/teams/%d/show', $team->id), $name->attr('href'));
            self::assertStringContainsString(
                ' has been deactivated. It no longer plays in the league. Leave it, then you can join another team or start your own.',
                $frame->filter('.your-team__none')->text(),
            );
            $links = $frame->filter('a.btn');
            self::assertCount(1, $links, 'leaving is the only action');
            self::assertSame(sprintf('/teams/%d/leave', $team->id), $links->attr('href'));
            self::assertSame('Leave ' . $team->name, trim($links->text()));
            self::assertCount(0, $frame->filter('.stats__item, .rline, .ledger'), 'no numbers of a team that no longer plays');

            // Without JavaScript the home page's note leads there too.
            $this->client->request('GET', '/');
            self::assertResponseIsSuccessful();
            $home = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString(sprintf('href="/teams/%d/leave"', $team->id), $home);
            self::assertStringNotContainsString(sprintf('href="/teams/%d/show"', $team->id), $home);
        } finally {
            $entityManager->rollback();
        }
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
