<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\ServerEntity;
use App\Entity\UserPresenceEntity;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DateTimeZone;
use DOMElement;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * "Online now" lists each player once: the league's game servers first, with
 * who plays there, then "Only on this website" (design/daylight README
 * "Players: 'Online now', each player once"). Only viewers who may open the
 * server tracker see the servers (the user, 2026-12-11); a callsign is
 * matched to the account of that name (docs/domain/servers.md).
 *
 * The servers answered just now, so the page asks none of them again.
 */
final class OnlineNowServersTest extends WebTestCase
{
    /** @var list<int> */
    private array $serverIds = [];

    /** @var list<int> players this test put online */
    private array $onlineIds = [];

    public function testAMemberSeesWhoPlaysOnEachServerThenTheRest(): void
    {
        $client = static::createClient();
        $users = static::getContainer()->get(UserRepository::class);
        $this->online('referee1');
        $this->online('player1');
        $this->server('Owl CTF', 5154, ['REFEREE1', 'admin1', 'roadkill']);
        $this->server('Owl CTF 2', 5155, []);
        $client->loginUser($users->findOneBy(['username' => 'admin1']));

        $frame = $this->fragment($client);

        $group = $this->group($frame, 'Owl CTF');
        self::assertSame('Owl CTF 3 playing', $this->squash($group->filter('h3')->text()));
        self::assertSame('league.bzflag.example:5154', trim($group->filter('.online-group__host')->text()));
        // League players first, by the name the server gave, matched whatever its case.
        self::assertSame(
            [
                ['referee1', 'also on this website'],
                ['admin1', 'not on this website'],
                ['roadkill', 'no league account'],
            ],
            $group->filter('.online-player')->each(fn (Crawler $card): array => [
                trim($card->filter('.online-player__name')->text()),
                trim($card->filter('.online-player__where')->text()),
            ]),
        );
        $referee = $users->findOneBy(['username' => 'referee1']);
        self::assertSame('/users/' . $referee->id . '/show', $group->filter('a.online-player__name')->first()->attr('href'));
        $guest = $group->filter('.online-player--guest');
        self::assertCount(1, $guest);
        self::assertCount(0, $guest->filter('a'), 'a callsign without an account has no page');
        self::assertSame('?', trim($guest->filter('.online-player__avatar')->text()));

        self::assertSame(
            'Owl CTF 2 league.bzflag.example:5155 nobody playing',
            $this->squash($frame->filter('p.online-group--empty')->text()),
        );

        $rest = $this->group($frame, 'Only on this website');
        $names = $rest->filter('.online-player__name')->each(static fn (Crawler $name): string => $name->text());
        self::assertContains('player1', $names);
        self::assertNotContains('referee1', $names, 'each player once: referee1 stands under the server');
        // The team alone: the list says when it was updated, not each card.
        self::assertCount(0, $rest->filter('time'));

        $note = $frame->filter('.online-players__note');
        self::assertSame('Updated just now · Server Tracker', $this->squash($note->text()));
        self::assertSame('/servers', $note->filter('a')->attr('href'));
        self::assertSame('0', $note->attr('data-updated-minutes'), 'the browser counts on from it when the connection is lost');
    }

    public function testWithNobodyOnlineASentenceLeadsToTheListBelow(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));

        $sentence = $this->fragment($client)->filter('.online-players__empty');

        self::assertSame('Nobody is online right now. The player list below shows when each player was last seen.', $this->squash($sentence->text()));
        self::assertSame('#all-players-title', $sentence->filter('a')->attr('href'));
        self::assertCount(1, $client->request('GET', '/users')->filter('h2#all-players-title'));
    }

    public function testACountWithoutNamesIsNotNobodyPlaying(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        // Stored before the tracker kept names, or from an answer that broke off.
        $this->server('Practice', 5156, [], 2);

        $frame = $this->fragment($client);

        self::assertSame('Practice 2 playing', $this->squash($this->group($frame, 'Practice')->filter('h3')->text()));
        self::assertStringNotContainsString('nobody playing', $frame->text());
    }

    public function testAServerSilentForTenMinutesIsOneQuietLine(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        // 9 minutes: one missed check still shows the last players (the user, 2026-12-11).
        $this->server('Owl CTF', 5154, ['roadkill'], null, new DateTimeImmutable('-9 minutes'));
        $this->server('Owl CTF 2', 5155, ['ghost'], null, new DateTimeImmutable('-18 minutes'));

        $frame = $this->fragment($client);

        self::assertSame('Owl CTF 1 playing', $this->squash($this->group($frame, 'Owl CTF')->filter('h3')->text()));
        $silent = $frame->filter('p.online-group--empty');
        self::assertSame('Owl CTF 2 league.bzflag.example:5155 no answer for 18 min', $this->squash($silent->text()));
        self::assertStringNotContainsString('ghost', $frame->text(), 'no names from a silent server');
    }

    /** Rounded as the age after a lost connection (design/daylight README "Online now: a game server that does not answer"). */
    #[TestWith(['-5 hours -10 minutes', '5 h'])]
    #[TestWith(['-25 hours', '1 day'])]
    #[TestWith(['-3 days', '3 days'])]
    public function testALongSilenceIsSaidInHoursOrDays(string $lastAnswer, string $age): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        $moment = new DateTimeImmutable($lastAnswer);
        $this->server('Owl CTF', 5154, [], null, $moment);

        $silent = $this->fragment($client)->filter('p.online-group--empty')->first();

        self::assertSame('Owl CTF league.bzflag.example:5154 no answer for ' . $age, $this->squash($silent->text()));
        self::assertSame($moment->setTimezone(new DateTimeZone('UTC'))->format('c'), $silent->filter('time')->attr('datetime'));
    }

    /** New, or its address was just changed: there is no time to count from. */
    public function testAServerThatNeverAnsweredHasNoAge(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        // As the form for a new server saves it: nothing has answered yet.
        $server = new ServerEntity();
        $server->name = 'Owl CTF';
        $server->owner = 'league';
        $server->host = 'league.bzflag.example';
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($server);
        $entityManager->flush();
        $this->serverIds[] = $server->id;

        $frame = $this->fragment($client);

        self::assertSame('Owl CTF league.bzflag.example:5154 no answer yet', $this->squash($frame->filter('p.online-group--empty')->first()->text()));
        // No server answers, so nothing was updated; the lines above give the ages.
        self::assertSame('Server Tracker', $this->squash($frame->filter('.online-players__note')->text()));
    }

    public function testAboveTwelvePeopleEveryGroupIsClosedBehindAButton(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        $this->online('referee1');
        // 12 on the server and referee1 on this website: 13 people online.
        $this->server('Owl CTF', 5154, array_map(static fn (int $i): string => 'guest' . $i, range(1, 12)));

        $frame = $this->fragment($client);

        $buttons = $frame->filter('.online-group h3 > button.online-group__toggle');
        self::assertCount(2, $buttons, 'the server and "Only on this website"');
        foreach ($buttons as $button) {
            self::assertInstanceOf(DOMElement::class, $button);
            self::assertSame('false', $button->getAttribute('aria-expanded'));
            $people = $frame->filter('#' . $button->getAttribute('aria-controls'));
            self::assertCount(1, $people);
            self::assertSame('until-found', $people->attr('hidden'));
            self::assertGreaterThan(0, $people->filter('.online-player')->count());
        }
        self::assertSame('Owl CTF 12 playing', $this->squash($buttons->first()->text()));
        // The address stays outside the button, to be copied.
        self::assertCount(0, $buttons->filter('.online-group__host'));
        self::assertSame('league.bzflag.example:5154', trim($this->group($frame, 'Owl CTF')->filter('.online-group__host')->text()));
    }

    public function testUpToTwelvePeopleEveryGroupIsOpen(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        $this->online('referee1');
        $this->server('Owl CTF', 5154, array_map(static fn (int $i): string => 'guest' . $i, range(1, 11)));

        $frame = $this->fragment($client);

        self::assertCount(0, $frame->filter('button.online-group__toggle, [hidden]'));
    }

    public function testAVisitorSeesOnlyThePlayersOnThisWebsite(): void
    {
        $client = static::createClient();
        $users = static::getContainer()->get(UserRepository::class);
        $this->online('referee1');
        $this->server('Owl CTF', 5154, ['referee1']);

        $frame = $this->fragment($client);

        self::assertCount(0, $frame->filter('.online-group'));
        self::assertCount(0, $frame->filter('.online-players__note'));
        self::assertStringNotContainsString('league.bzflag.example', $frame->html());
        self::assertContains('referee1', $frame->filter('.online-player__name')->each(static fn (Crawler $n): string => $n->text()));
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Each test counts who is online: it starts with nobody.
        static::bootKernel();
        static::getContainer()->get(EntityManagerInterface::class)
            ->createQuery('DELETE FROM ' . UserPresenceEntity::class . ' p')
            ->execute();
        static::ensureKernelShutdown();
    }

    protected function tearDown(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($this->serverIds as $id) {
            $server = $entityManager->find(ServerEntity::class, $id);
            if ($server !== null) {
                $entityManager->remove($server);
            }
        }
        $entityManager->flush();
        // Other tests count who is online: leave nobody behind.
        $entityManager->createQuery('DELETE FROM ' . UserPresenceEntity::class . ' p WHERE p.user IN (:ids)')
            ->setParameter('ids', $this->onlineIds)
            ->execute();
        parent::tearDown();
    }

    private function online(string $username): void
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        static::getContainer()->get(UserPresenceRepository::class)->touch($user, new DateTimeImmutable());
        $this->onlineIds[] = $user->id;
    }

    /** @param list<string> $callsigns */
    private function server(string $name, int $port, array $callsigns, ?int $count = null, ?DateTimeImmutable $lastAnswer = null): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $server = new ServerEntity();
        $server->name = $name;
        $server->owner = 'league';
        $server->host = 'league.bzflag.example';
        $server->port = $port;
        $server->currentPlayers = $count ?? count($callsigns);
        $server->currentCallsigns = $callsigns;
        $server->lastPlayerUpdate = $lastAnswer ?? new DateTimeImmutable();
        $entityManager->persist($server);
        $entityManager->flush();
        $this->serverIds[] = $server->id;
    }

    private function fragment(KernelBrowser $client): Crawler
    {
        $crawler = $client->request('GET', '/users/online');
        self::assertResponseIsSuccessful();

        return $crawler->filter('turbo-frame#online-now');
    }

    private function group(Crawler $frame, string $title): Crawler
    {
        $group = $frame->filter('section.online-group')->reduce(
            fn (Crawler $section): bool => str_starts_with($this->squash($section->filter('h3')->text()), $title . ' '),
        );
        self::assertCount(1, $group, $title);

        return $group;
    }

    private function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
