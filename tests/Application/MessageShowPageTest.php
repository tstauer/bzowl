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
 * Breadcrumb on the message view page: its folder link must return to the
 * folder the message occupies for the viewing user -- the inbox for a received
 * message, the Sent folder for the sender's own copy. (An earlier back link
 * hardcoded the inbox, so the sender's post-send redirect dead-ended there.)
 */
final class MessageShowPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One shared kernel: keeps the transaction (and its rows) alive
        // across the client requests below (same pattern as
        // MessageCreatePageTest, whose rollback-on-teardown this also mirrors).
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

    public function testTheBrowsersTabNamesTheSubject(): void
    {
        $player = $this->fixtureUser('player1');
        $message = $this->persistMessageWithFolderCopy($this->fixtureUser('player2'), $player, $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertPageTitleSame($message->subject . ' · BZOWL');
    }

    public function testBreadcrumbOnReceivedMessageLeadsToTheInbox(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX);

        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $links = $crawler->filter('nav.breadcrumb a');
        self::assertSame(['/messages', '/messages/folder/inbox'], $links->extract(['href']));
        self::assertSame(['Messages', 'Inbox'], $links->extract(['_text']));
        // Not the subject: the heading right below says it (the user, 2026-11-06).
        self::assertSame('Message', $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
    }

    public function testBreadcrumbOnSentMessageLeadsToTheSentFolder(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player, $player2, $player, MessageFolderEnum::OUTBOX);

        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $links = $crawler->filter('nav.breadcrumb a');
        self::assertSame(['/messages', '/messages/folder/outbox'], $links->extract(['href']));
        self::assertSame(['Messages', 'Sent'], $links->extract(['_text']));
        // Not the subject: the heading right below says it (the user, 2026-11-06).
        self::assertSame('Message', $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
    }

    public function testViewingAnUnreadMessageClearsItsNewBadgeInTheInbox(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy(
            $player2,
            $player,
            $player,
            MessageFolderEnum::INBOX,
            MessageStatusEnum::UNREAD,
        );

        $this->logInAsFixturePersona('player1');

        // Precondition: the unread message carries the "New" badge in the inbox.
        $inboxItem = $this->inboxListItem($message);
        self::assertStringContainsString('message-list-item--unread', (string) $inboxItem->attr('class'));
        self::assertCount(1, $inboxItem->filter('.badge'));

        $this->client->request('GET', sprintf('/messages/%d/show', $message->id));
        self::assertResponseIsSuccessful();

        $inboxItem = $this->inboxListItem($message);
        self::assertStringNotContainsString('message-list-item--unread', (string) $inboxItem->attr('class'));
        self::assertCount(0, $inboxItem->filter('.badge'));
    }

    private function inboxListItem(MessageEntity $message): Crawler
    {
        $crawler = $this->client->request('GET', '/messages/folder/inbox');
        self::assertResponseIsSuccessful();

        $link = $crawler->filter(sprintf('li.message-list-item > a[href="/messages/%d/show"]', $message->id));
        self::assertCount(1, $link, 'The message under test must be listed in the inbox.');

        return $link->ancestors()->first();
    }

    /**
     * Web addresses in the text are links (the user, 2026-11-07): this
     * website's opens here, another site's says so and opens a new tab.
     */
    public function testAddressesInTheTextAreLinks(): void
    {
        $player = $this->fixtureUser('player1');
        $own = $_SERVER['DEFAULT_URI'] . '/teams/7/show#invitation';
        $message = $this->persistMessageWithFolderCopy($this->fixtureUser('player2'), $player, $player, MessageFolderEnum::INBOX,
            content: "Open {$own}.\nMap: https://forums.bzflag.org/viewtopic.php?t=4521 <b>bold</b>");
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        $body = $crawler->filter('.message-view__body');
        $links = $body->filter('a');
        self::assertCount(2, $links);
        self::assertSame($own, $links->eq(0)->attr('href'));
        self::assertSame($own, $links->eq(0)->text());
        self::assertNull($links->eq(0)->attr('target'));
        $external = $links->eq(1);
        self::assertSame('https://forums.bzflag.org/viewtopic.php?t=4521', $external->attr('href'));
        self::assertSame('_blank', $external->attr('target'));
        self::assertSame('noopener noreferrer', $external->attr('rel'));
        self::assertCount(1, $external->filter('svg.link__ext'));
        self::assertSame(' (external, opens in a new tab)', $external->filter('.visually-hidden')->text(normalizeWhitespace: false));
        // Written markup stays text; the line break and the full stop stay as written.
        self::assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $body->html());
        self::assertSame("Open {$own}.\nMap: https://forums.bzflag.org/viewtopic.php?t=4521 (external, opens in a new tab) <b>bold</b>", $body->text(normalizeWhitespace: false));
    }

    /**
     * The league writes without a person: its owl and name, no Reply, and a
     * line that says so (design/daylight README "Invitations: a note, ended
     * invitations, a notice after sending").
     */
    public function testAMessageFromTheLeagueCannotBeAnswered(): void
    {
        $player = $this->fixtureUser('player1');
        $message = $this->persistMessageWithFolderCopy(null, $player, $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $item = $this->inboxListItem($message);
        self::assertSame('BZOWL', trim($item->filter('.message-list-item__sender')->text()));
        self::assertStringContainsString('owl-favicon', (string) $item->filter('img.avatar')->attr('src'));

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));
        self::assertResponseIsSuccessful();
        $sender = $crawler->filter('.message-view__author');
        self::assertSame('BZOWL', trim($sender->text()));
        self::assertStringContainsString('owl-favicon', (string) $sender->filter('img.avatar')->attr('src'));
        self::assertSame('An automatic message from the league; replies are not possible.', trim($crawler->filter('.message-view__automatic')->text()));
        self::assertCount(0, $crawler->filter(sprintf('a[href="/messages/%d/reply"]', $message->id)));
        self::assertCount(1, $crawler->filter(sprintf('a[href="/messages/%d/delete"]', $message->id)));

        $crawler = $this->client->request('GET', sprintf('/messages/%d/delete', $message->id));
        self::assertStringContainsString('BZOWL', $crawler->filter('.confirm .message-list-item__sender')->text());

        $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));
        self::assertResponseStatusCodeSame(404);
    }

    /** Who, to whom, when: players and teams as chips (design/daylight page message). */
    public function testTheHeadNamesSenderRecipientsAndTime(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX);
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy([]);
        self::assertNotNull($team);
        $message->addressedTeams->add($team);
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        $head = $this->client->request('GET', sprintf('/messages/%d/show', $message->id))->filter('.message-view__meta');

        self::assertSame(['From', 'To', 'Sent'], $head->filter('dt')->each(static fn(Crawler $t): string => trim($t->text())));
        self::assertSame(
            [sprintf('/users/%d/show', $player2->id), sprintf('/users/%d/show', $player->id), sprintf('/teams/%d/show', $team->id)],
            $head->filter('a.recipient')->extract(['href']),
        );
        self::assertSame('player2', trim($head->filter('.message-view__author a.recipient')->text(null, true), " \u{200B}P"));
        self::assertStringEndsWith($team->name . ' team', trim($head->filter('a.recipient--team')->text()));
        self::assertSame('full', $head->filter('time')->attr('data-when-style-value'));
    }

    /** "Reply to all" only where it reaches more people than "Reply" (the user, 2026-12-12). */
    public function testReplyToAllStandsBesideReplyWhenOthersTookPart(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $alone = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX);
        $group = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX);
        $group->addressedUsers->add($this->fixtureUser('admin1'));
        $own = $this->persistMessageWithFolderCopy($player, $player2, $player, MessageFolderEnum::OUTBOX);
        $own->addressedUsers->add($this->fixtureUser('admin1'));
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        self::assertSame(['Reply', 'Delete'], $this->actions($alone));
        self::assertSame(['Reply', 'Reply to all', 'Delete'], $this->actions($group));
        // One's own message: "Reply" already goes to everyone it was sent to.
        self::assertSame(['Reply', 'Delete'], $this->actions($own));
    }

    /** @return list<string> */
    private function actions(MessageEntity $message): array
    {
        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));
        self::assertCount(1, $crawler->filter('.message-view__footer .btn--primary'));

        return $crawler->filter('.message-view__footer a')->each(static fn(Crawler $a): string => trim($a->text()));
    }

    /**
     * The messages this one answers, newest first, each with its beginning;
     * only those the viewer has a copy of (design/daylight page message).
     */
    public function testEarlierMessagesOfTheConversation(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $first = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX, content: "The first\n\none.");
        $foreign = $this->persistMessageWithFolderCopy($player2, $this->fixtureUser('admin1'), $this->fixtureUser('admin1'), MessageFolderEnum::INBOX, content: 'Not for player1.');
        $foreign->parent = $first;
        $deleted = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX, content: 'Deleted by player1.');
        $deleted->parent = $foreign;
        $deleted->recipients->first()->isDeleted = true;
        $answer = $this->persistMessageWithFolderCopy($player, $player2, $player, MessageFolderEnum::OUTBOX, MessageStatusEnum::READ, 'The answer.');
        $answer->parent = $deleted;
        $last = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX, content: 'The last one.');
        $last->parent = $answer;
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $last->id));

        $thread = $crawler->filter('section.message-thread');
        self::assertSame('Earlier in this conversation', trim($thread->filter('h2')->text()));
        self::assertSame(
            [sprintf('/messages/%d/show', $answer->id), sprintf('/messages/%d/show', $first->id)],
            $thread->filter('a')->extract(['href']),
        );
        self::assertSame(['The answer.', 'The first one.'], $thread->filter('.message-list-item__snippet')->each(static fn(Crawler $s): string => trim($s->text())));
        self::assertStringNotContainsString('Not for player1.', $crawler->text());

        self::assertCount(0, $this->client->request('GET', sprintf('/messages/%d/show', $first->id))->filter('.message-thread'));
    }

    public function testAMessageFromAPlayerKeepsItsReply(): void
    {
        $player = $this->fixtureUser('player1');
        $message = $this->persistMessageWithFolderCopy($this->fixtureUser('player2'), $player, $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertCount(1, $crawler->filter(sprintf('a[href="/messages/%d/reply"]', $message->id)));
        self::assertCount(0, $crawler->filter('.message-view__automatic'));
    }

    /**
     * Deterministic login through the test-only route (TestLoginAuthenticator):
     * unknown personas fail visibly instead of being created implicitly.
     */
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

    /**
     * Persists a single-copy message directly (MessageService is bypassed in
     * tests): the viewing user's folder row is what the voter's recipient
     * check -- and the back link -- keys on.
     */
    private function persistMessageWithFolderCopy(
        ?UserEntity $sender,
        UserEntity $addressedUser,
        UserEntity $copyOwner,
        MessageFolderEnum $folder,
        MessageStatusEnum $status = MessageStatusEnum::READ,
        string $content = 'Body of the message under test.',
    ): MessageEntity {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Back link page test';
        $message->content = $content;
        $message->addressedUsers->add($addressedUser);

        $copy = new MessageRecipientEntity();
        $copy->user = $copyOwner;
        $copy->folder = $folder;
        $copy->status = $status;
        $message->addRecipient($copy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }
}
