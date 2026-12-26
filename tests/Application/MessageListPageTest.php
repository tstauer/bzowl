<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Unread counter on the Inbox folder tab. It must track the viewer's unread
 * inbox copies on every folder page -- the pre-fix controller hardcoded 0, so
 * the badge never appeared. Fixture messages may already be unread for the
 * persona, so the assertions work on the delta this test introduces.
 */
final class MessageListPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One shared kernel keeps the transaction alive across requests;
        // rolled back on teardown so fixture data stays untouched.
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

    public function testInboxBadgeCountsUnreadMessagesAndDropsWhenOneIsRead(): void
    {
        $this->logInAsFixturePersona('player1');
        $before = $this->inboxBadgeCount('/messages');

        // Loaded after the requests above: each request resets the entity
        // manager, which would detach users fetched earlier.
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');

        $unread = $this->persistInboxCopy($player2, $player, MessageStatusEnum::UNREAD);
        $this->persistInboxCopy($player2, $player, MessageStatusEnum::UNREAD);
        $this->persistInboxCopy($player2, $player, MessageStatusEnum::READ);

        $this->assertSame($before + 2, $this->inboxBadgeCount('/messages'));
        // The folder tabs are shared, so the Sent folder shows the same count.
        $this->assertSame($before + 2, $this->inboxBadgeCount('/messages/folder/outbox'));

        $this->client->request('GET', sprintf('/messages/%d/show', $unread->id));
        self::assertResponseIsSuccessful();

        $this->assertSame($before + 1, $this->inboxBadgeCount('/messages'));
    }

    /**
     * Each message in the list shows its sender's picture, else the initial
     * (design/daylight/README.md "Messages: the sender's picture"). The
     * picture's alt text is empty: the name stands beside it.
     */
    public function testAMessageShowsItsSendersPicture(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $player2->avatarFilename = 'sender-picture.png';
        $message = $this->persistInboxCopy($player2, $player, MessageStatusEnum::UNREAD, 'Sender picture test');

        $this->logInAsFixturePersona('player1');
        $link = $this->listItemLink('/messages', $message);

        $picture = $link->filter('img.avatar.avatar--img');
        self::assertCount(1, $picture);
        self::assertSame('/uploads/avatars/sender-picture.png', $picture->attr('src'));
        self::assertSame('', $picture->attr('alt'));
        self::assertSame(['36', '36'], [$picture->attr('width'), $picture->attr('height')]);
        self::assertCount(0, $link->filter('span.avatar'));
        // Before the subject, the first thing in the row.
        self::assertSame('img', $link->children()->first()->nodeName());
    }

    public function testASenderWithoutAPictureShowsTheInitial(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $player2->avatarFilename = null;
        $message = $this->persistInboxCopy($player2, $player, MessageStatusEnum::READ, 'Sender initial test');

        $this->logInAsFixturePersona('player1');
        $link = $this->listItemLink('/messages', $message);

        $initial = $link->filter('span.avatar');
        self::assertCount(1, $initial);
        self::assertSame('P', $initial->text());
        self::assertSame('true', $initial->attr('aria-hidden'));
        self::assertCount(0, $link->filter('img'));
        self::assertSame('span', $link->children()->first()->nodeName());
    }

    public function testTheHeadAndTheFolderTabs(): void
    {
        $player = $this->fixtureUser('player1');
        $this->persistInboxCopy($this->fixtureUser('player2'), $player, MessageStatusEnum::UNREAD);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', '/messages');
        self::assertSame('Messages', trim($crawler->filter('main h1')->text()));
        self::assertSame('/messages/create', $crawler->filter('main .page-header ~ * a.btn--primary, main .page-header a.btn--primary')->attr('href'));
        self::assertSame('New message', trim($crawler->filter('main a.btn--primary')->text()));
        $tabs = $crawler->filter('nav.folder-tabs a.folder-tab');
        self::assertSame(['/messages/folder/inbox', '/messages/folder/outbox'], $tabs->extract(['href']));
        self::assertMatchesRegularExpression('/^Inbox \d+ unread$/', trim($tabs->eq(0)->text()));
        self::assertSame('Sent', trim($tabs->eq(1)->text()));
        self::assertSame(['page', null], $tabs->each(static fn(Crawler $tab): ?string => $tab->attr('aria-current')));

        $tabs = $this->client->request('GET', '/messages/folder/outbox')->filter('nav.folder-tabs a.folder-tab');
        self::assertSame([null, 'page'], $tabs->each(static fn(Crawler $tab): ?string => $tab->attr('aria-current')));
    }

    /** Who, when, what, and how it begins (design/daylight page messages). */
    public function testARowSaysWhoWhenWhatAndHowItBegins(): void
    {
        $player = $this->fixtureUser('player1');
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy([]);
        self::assertNotNull($team);
        $message = $this->persistInboxCopy($this->fixtureUser('player2'), $player, MessageStatusEnum::UNREAD, 'Row test');
        $message->content = "Hello,\n\n  see <b>https://example.org</b> " . str_repeat('and so on ', 60);
        $message->addressedTeams->add($team);
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        $link = $this->listItemLink('/messages', $message);

        self::assertSame('li', $link->ancestors()->first()->nodeName());
        self::assertSame('player2', trim($link->filter('.message-list-item__sender')->text()));
        self::assertSame('to team ' . $team->name, trim($link->filter('.message-list-item__to')->text()));
        self::assertSame('ago', $link->filter('.message-list-item__date time')->attr('data-when-style-value'));
        self::assertSame('Unread: Row test', trim($link->filter('.message-list-item__subject')->text()));
        self::assertSame('true', $link->filter('.badge')->attr('aria-hidden'));
        $snippet = trim($link->filter('.message-list-item__snippet')->text());
        self::assertStringStartsWith('Hello, see <b>https://example.org</b> and so on', $snippet);
        self::assertStringEndsWith('…', $snippet);
        self::assertLessThanOrEqual(161, mb_strlen($snippet));
    }

    public function testAReadMessageToOnePersonHasNoTeamLineAndNoMark(): void
    {
        $message = $this->persistInboxCopy($this->fixtureUser('player2'), $this->fixtureUser('player1'), MessageStatusEnum::READ, 'Read row test');
        $this->logInAsFixturePersona('player1');

        $link = $this->listItemLink('/messages', $message);

        self::assertCount(0, $link->filter('.message-list-item__to'));
        self::assertCount(0, $link->filter('.badge'));
        self::assertSame('Read row test', trim($link->filter('.message-list-item__subject')->text()));
        self::assertSame('Body of the message under test.', trim($link->filter('.message-list-item__snippet')->text()));
    }

    private function listItemLink(string $path, MessageEntity $message): Crawler
    {
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        $link = $crawler->filter(sprintf('a.message-list-item__link[href="/messages/%d/show"]', $message->id));
        self::assertCount(1, $link);

        return $link;
    }

    /**
     * The badge is omitted entirely at zero, which reads as a count of 0.
     */
    private function inboxBadgeCount(string $path): int
    {
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        $badge = $crawler->filter('nav.folder-tabs a[href="/messages/folder/inbox"] .badge');

        return $badge->count() === 0 ? 0 : (int) trim($badge->text());
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }

    private function fixtureUser(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function persistInboxCopy(UserEntity $sender, UserEntity $recipient, MessageStatusEnum $status, string $subject = 'Unread badge page test'): MessageEntity
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = $subject;
        $message->content = 'Body of the message under test.';
        $message->addressedUsers->add($recipient);

        $copy = new MessageRecipientEntity();
        $copy->user = $recipient;
        $copy->folder = MessageFolderEnum::INBOX;
        $copy->status = $status;
        $message->addRecipient($copy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }
}
