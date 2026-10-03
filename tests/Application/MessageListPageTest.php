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
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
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
     * The badge is omitted entirely at zero, which reads as a count of 0.
     */
    private function inboxBadgeCount(string $path): int
    {
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        $badge = $crawler->filter('nav.message-folders a[href="/messages/folder/inbox"] .badge');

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

    private function persistInboxCopy(UserEntity $sender, UserEntity $recipient, MessageStatusEnum $status): MessageEntity
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Unread badge page test';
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
