<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A player's picture uploaded on this site, else the initial, shows in the
 * round avatar before the callsign: the player list, the team roster and
 * the captain under "About", and the head of the player page
 * (docs/design/daylight.md "Player pictures";
 * design/daylight/README.md "Players: the player's picture"). The picture
 * stands alone in its box with an empty alt text, as the callsign stands
 * beside it.
 */
final class PlayerPicturePageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testThePlayerListShowsThePictureBeforeTheCallsign(): void
    {
        $referee = $this->fixtureUser('referee1');
        $referee->avatarFilename = 'player-picture.png';
        $this->entityManager->flush();
        $this->logInAs('referee1');

        $cell = $this->playerListCell($referee);

        $this->assertPictureFirst($cell, 36);
    }

    public function testWithoutAPictureThePlayerListShowsTheInitial(): void
    {
        $referee = $this->fixtureUser('referee1');
        $referee->avatarFilename = null;
        $this->entityManager->flush();
        $this->logInAs('referee1');

        $cell = $this->playerListCell($referee);

        $this->assertInitialFirst($cell, 'R');
    }

    public function testTheRosterShowsThePictureBeforeTheCallsign(): void
    {
        $team = $this->persistTeamOf('teamleader1', 'player-picture.png');
        $this->logInAs('teamleader1');

        $crawler = $this->teamPage($team);

        $this->assertPictureFirst($crawler->filter('table.roster tbody th.roster__player')->first(), 36);
    }

    public function testWithoutAPictureTheRosterShowsTheInitial(): void
    {
        $team = $this->persistTeamOf('teamleader1', null);
        $this->logInAs('teamleader1');

        $crawler = $this->teamPage($team);

        $this->assertInitialFirst($crawler->filter('table.roster tbody th.roster__player')->first(), 'T');
    }

    public function testAboutTheTeamShowsTheCaptainsPicture(): void
    {
        $team = $this->persistTeamOf('teamleader1', 'player-picture.png');
        $this->logInAs('teamleader1');

        $crawler = $this->teamPage($team);

        $this->assertPictureFirst($this->captainCell($crawler), 28);
    }

    public function testWithoutAPictureAboutTheTeamShowsTheCaptainsInitial(): void
    {
        $team = $this->persistTeamOf('teamleader1', null);
        $this->logInAs('teamleader1');

        $crawler = $this->teamPage($team);

        $this->assertInitialFirst($this->captainCell($crawler), 'T');
    }

    public function testThePlayerPageShowsThePictureBeforeTheCallsign(): void
    {
        $referee = $this->fixtureUser('referee1');
        $referee->avatarFilename = 'player-picture.png';
        $this->entityManager->flush();
        $this->logInAs('teamleader1');

        $title = $this->playerPageTitle($referee);

        $first = $title->children()->first();
        self::assertSame('img', $first->nodeName());
        self::assertSame('avatar avatar--img', $first->attr('class'));
        self::assertSame('/uploads/avatars/player-picture.png', $first->attr('src'));
        self::assertSame('', $first->attr('alt'));
        self::assertSame(['36', '36'], [$first->attr('width'), $first->attr('height')]);
        self::assertStringStartsWith('referee1', trim($title->text()));
        // At avatar size only: not large among the facts as well.
        self::assertCount(1, $this->client->getCrawler()->filter('.card img[src="/uploads/avatars/player-picture.png"]'));
    }

    public function testWithoutAPictureThePlayerPageShowsTheInitial(): void
    {
        $referee = $this->fixtureUser('referee1');
        $referee->avatarFilename = null;
        $this->entityManager->flush();
        $this->logInAs('teamleader1');

        $title = $this->playerPageTitle($referee);

        $first = $title->children()->first();
        self::assertSame('span', $first->nodeName());
        self::assertSame('avatar', $first->attr('class'));
        self::assertSame('true', $first->attr('aria-hidden'));
        self::assertSame('R', $first->text());
    }

    private function assertPictureFirst(Crawler $cell, int $size): void
    {
        self::assertCount(1, $cell);
        $first = $this->firstPlayerElement($cell);
        self::assertSame('img', $first->nodeName());
        self::assertSame('avatar avatar--img', $first->attr('class'));
        self::assertSame('/uploads/avatars/player-picture.png', $first->attr('src'));
        self::assertSame('', $first->attr('alt'));
        self::assertSame([(string) $size, (string) $size], [$first->attr('width'), $first->attr('height')]);
        // Alone in its box: no initial behind or beside it.
        self::assertCount(0, $cell->filter('span.avatar'));
    }

    private function assertInitialFirst(Crawler $cell, string $initial): void
    {
        self::assertCount(1, $cell);
        $first = $this->firstPlayerElement($cell);
        self::assertSame('span', $first->nodeName());
        self::assertSame('avatar', $first->attr('class'));
        self::assertSame('true', $first->attr('aria-hidden'));
        self::assertSame($initial, $first->text());
        self::assertCount(0, $cell->filter('img.avatar'));
    }

    /**
     * The avatar comes first, before the callsign's link.
     */
    private function firstPlayerElement(Crawler $cell): Crawler
    {
        $avatar = $cell->filter('.avatar');
        self::assertCount(1, $avatar);
        $link = $cell->filter('a[href*="/users/"]')->first();
        self::assertCount(1, $link);
        // The callsign's link is a later sibling of the avatar, or inside one.
        $following = $avatar->nextAll()->reduce(
            static fn(Crawler $node): bool => $node->matches('a[href*="/users/"]') || $node->filter('a[href*="/users/"]')->count() > 0,
        );
        self::assertGreaterThan(0, $following->count(), 'The callsign follows the avatar.');

        return $avatar;
    }

    private function playerListCell(UserEntity $user): Crawler
    {
        // Just seen, so on the first page.
        $this->entityManager->getRepository(UserPresenceEntity::class)->touch(
            $this->entityManager->find(UserEntity::class, $user->id),
            new DateTimeImmutable(),
        );
        $crawler = $this->client->request('GET', '/users');
        self::assertResponseIsSuccessful();
        $row = $crawler->filter(sprintf('table tbody tr:has(a[href="/users/%d/show"])', $user->id));
        self::assertCount(1, $row);

        return $row->children()->first();
    }

    private function playerPageTitle(UserEntity $user): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $user->id));
        self::assertResponseIsSuccessful();
        $title = $crawler->filter('h1.card__title');
        self::assertCount(1, $title);

        return $title;
    }

    private function captainCell(Crawler $crawler): Crawler
    {
        return $crawler->filter('dl dt:contains("Captain") + dd');
    }

    private function teamPage(TeamEntity $team): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function persistTeamOf(string $username, ?string $picture): TeamEntity
    {
        $captain = $this->fixtureUser($username);
        $captain->avatarFilename = $picture;
        $team = new TeamEntity($captain);
        $team->name = 'Picture team ' . bin2hex(random_bytes(3));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }

    private function fixtureUser(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s".', $username));

        return $user;
    }
}
