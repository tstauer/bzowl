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

/**
 * Back link on the message view page: it must return to the folder the message
 * occupies for the viewing user -- the inbox for a received message, the Sent
 * folder for the sender's own copy. (The pre-fix link hardcoded the inbox, so
 * the sender's post-send redirect dead-ended as "Back to Inbox".)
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

    public function testBackLinkOnReceivedMessageReturnsToTheInbox(): void
    {
        $player = $this->fixtureUser('player');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player2, $player, $player, MessageFolderEnum::INBOX);

        $this->logInAsFixturePersona('player');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $backLink = $crawler->filter('nav[aria-label="Message controls"] a.btn--secondary');
        self::assertCount(1, $backLink);
        self::assertSame('/messages/folder/inbox', $backLink->attr('href'));
        self::assertStringContainsString('Back to Inbox', $backLink->text());
    }

    public function testBackLinkOnSentMessageReturnsToTheSentFolder(): void
    {
        $player = $this->fixtureUser('player');
        $player2 = $this->fixtureUser('player2');
        $message = $this->persistMessageWithFolderCopy($player, $player2, $player, MessageFolderEnum::OUTBOX);

        $this->logInAsFixturePersona('player');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $backLink = $crawler->filter('nav[aria-label="Message controls"] a.btn--secondary');
        self::assertCount(1, $backLink);
        self::assertSame('/messages/folder/outbox', $backLink->attr('href'));
        self::assertStringContainsString('Back to Sent', $backLink->text());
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
    ): MessageEntity {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Back link page test';
        $message->content = 'Body of the message under test.';
        $message->addressedUsers->add($addressedUser);

        $copy = new MessageRecipientEntity();
        $copy->user = $copyOwner;
        $copy->folder = $folder;
        $copy->status = MessageStatusEnum::READ;
        $message->addRecipient($copy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }
}
