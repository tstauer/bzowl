<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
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
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testBreadcrumbOnReceivedMessageLeadsToTheInbox(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX);

        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $backLink = $crawler->filter('nav.breadcrumb a');
        self::assertCount(1, $backLink);
        self::assertSame('/messages/folder/inbox', $backLink->attr('href'));
        self::assertSame('Inbox', $backLink->text());
        self::assertSame('Back link page test', $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
    }

    public function testBreadcrumbOnSentMessageLeadsToTheSentFolder(): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player, $player2, $player, MessageFolderEnum::OUTBOX);

        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $backLink = $crawler->filter('nav.breadcrumb a');
        self::assertCount(1, $backLink);
        self::assertSame('/messages/folder/outbox', $backLink->attr('href'));
        self::assertSame('Sent', $backLink->text());
        self::assertSame('Back link page test', $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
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

        $link = $crawler->filter(sprintf('article.message-list-item > a[href="/messages/%d/show"]', $message->id));
        self::assertCount(1, $link, 'The message under test must be listed in the inbox.');

        return $link->ancestors()->first();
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
        UserEntity $sender,
        UserEntity $addressedUser,
        UserEntity $copyOwner,
        MessageFolderEnum $folder,
        MessageStatusEnum $status = MessageStatusEnum::READ,
    ): MessageEntity {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Back link page test';
        $message->content = 'Body of the message under test.';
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
