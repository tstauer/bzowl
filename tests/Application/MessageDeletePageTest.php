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
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Deleting a message is a per-recipient soft delete: the viewer's folder copy
 * is flagged, the message and every other copy stay. The show page links to a
 * CSRF-protected confirmation page, which returns to the folder the copy was in.
 */
final class MessageDeletePageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One shared kernel: keeps the transaction (and its rows) alive
        // across the client requests below (same pattern as MessageShowPageTest).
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

    public function testShowPageLinksToTheDeleteConfirmation(): void
    {
        [$message] = $this->persistMessage($this->fixtureUser('player2'), $this->fixtureUser('player1'));

        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        $deleteLink = $crawler->filter('.message-view__footer a.btn--danger');
        self::assertCount(1, $deleteLink);
        self::assertSame(sprintf('/messages/%d/delete', $message->id), $deleteLink->attr('href'));
        self::assertCount(0, $crawler->filter('.message-view__footer button'), 'The inert delete button must be gone.');
    }

    public function testShowPageHidesDeleteWithoutDeletePermission(): void
    {
        // The teamleader persona holds MESSAGE_VIEW but not MESSAGE_DELETE.
        [$message] = $this->persistMessage($this->fixtureUser('player1'), $this->fixtureUser('teamleader1'));

        $this->logInAsFixturePersona('teamleader1');
        $crawler = $this->client->request('GET', sprintf('/messages/%d/show', $message->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.message-view__footer .btn--danger'));
    }

    public function testConfirmationPageRendersACsrfProtectedForm(): void
    {
        [$message] = $this->persistMessage($this->fixtureUser('player2'), $this->fixtureUser('player1'));

        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', sprintf('/messages/%d/delete', $message->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Delete message');
        self::assertSelectorTextContains('.confirm .message-list-item', 'Message delete page test');
        self::assertCount(1, $crawler->filter('form input[type="hidden"][name="message_delete[_token]"]'));
        self::assertSame('Delete message', trim($crawler->filter('.form-actions button.btn--danger .btn__label')->text()));
        self::assertSame(
            sprintf('/messages/%d/show', $message->id),
            $crawler->filter('.form-actions a.btn--quiet')->attr('href'),
        );
    }

    public static function provideFolders(): array
    {
        return [
            'received copy returns to the inbox' => [MessageFolderEnum::INBOX],
            'sent copy returns to the Sent folder' => [MessageFolderEnum::OUTBOX],
        ];
    }

    #[DataProvider('provideFolders')]
    public function testConfirmingSoftDeletesOnlyTheViewersCopy(MessageFolderEnum $folder): void
    {
        $player = $this->fixtureUser('player1');
        $player2 = $this->fixtureUser('player2');
        [$message, $ownCopy, $otherCopy] = $folder === MessageFolderEnum::INBOX
            ? $this->persistMessage($player2, $player)
            : $this->persistMessage($player, $player2, ownerIsSender: true);

        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', sprintf('/messages/%d/delete', $message->id));
        $this->client->submit($crawler->selectButton('Delete message')->form());

        self::assertResponseRedirects(sprintf('/messages/folder/%s', $folder->value));

        self::assertTrue($this->reload($ownCopy)->isDeleted);
        self::assertFalse($this->reload($otherCopy)->isDeleted, 'The other participant keeps their copy.');
        self::assertNotNull($this->entityManager->find(MessageEntity::class, $message->id), 'The message itself is never hard-deleted.');

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Message delete page test', $crawler->filter('main')->text());
    }

    public function testDeletedCopyCanNoLongerBeOpened(): void
    {
        [$message, $ownCopy] = $this->persistMessage($this->fixtureUser('player2'), $this->fixtureUser('player1'));
        $ownCopy->isDeleted = true;
        $this->entityManager->flush();

        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', sprintf('/messages/%d/show', $message->id));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', sprintf('/messages/%d/delete', $message->id));
        self::assertResponseStatusCodeSame(403);
    }

    public function testInvalidCsrfTokenDoesNotDelete(): void
    {
        [$message, $ownCopy] = $this->persistMessage($this->fixtureUser('player2'), $this->fixtureUser('player1'));

        $this->logInAsFixturePersona('player1');
        $this->client->request(
            'POST',
            sprintf('/messages/%d/delete', $message->id),
            ['message_delete' => ['_token' => 'not-a-valid-token']],
            server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_REFERER' => 'https://evil.example/'],
        );

        self::assertResponseStatusCodeSame(422);
        self::assertFalse($this->reload($ownCopy)->isDeleted);
    }

    public function testNonRecipientIsDenied(): void
    {
        [$message, $ownCopy] = $this->persistMessage($this->fixtureUser('player2'), $this->fixtureUser('player1'));

        // The referee holds MESSAGE_DELETE but has no copy of this message.
        $this->logInAsFixturePersona('referee1');

        $this->client->request('GET', sprintf('/messages/%d/delete', $message->id));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', sprintf('/messages/%d/delete', $message->id));
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reload($ownCopy)->isDeleted);
    }

    /**
     * The kernel resets the entity manager between client requests, so the
     * copy is fetched afresh (still inside the test transaction).
     */
    private function reload(MessageRecipientEntity $copy): MessageRecipientEntity
    {
        $this->entityManager->clear();
        $reloaded = $this->entityManager->find(MessageRecipientEntity::class, $copy->id);
        self::assertNotNull($reloaded);

        return $reloaded;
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
     * Persists a message from $sender to $addressee with both folder copies
     * (MessageService is bypassed in tests). Returns [message, owner's copy,
     * other participant's copy]; the owner is the addressee unless
     * $ownerIsSender is set.
     *
     * @return array{MessageEntity, MessageRecipientEntity, MessageRecipientEntity}
     */
    private function persistMessage(UserEntity $sender, UserEntity $addressee, bool $ownerIsSender = false): array
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Message delete page test';
        $message->content = 'Body of the message under test.';
        $message->addressedUsers->add($addressee);

        $sentCopy = new MessageRecipientEntity();
        $sentCopy->user = $sender;
        $sentCopy->folder = MessageFolderEnum::OUTBOX;
        $sentCopy->status = MessageStatusEnum::READ;
        $message->addRecipient($sentCopy);

        $receivedCopy = new MessageRecipientEntity();
        $receivedCopy->user = $addressee;
        $receivedCopy->folder = MessageFolderEnum::INBOX;
        $receivedCopy->status = MessageStatusEnum::UNREAD;
        $message->addRecipient($receivedCopy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $ownerIsSender
            ? [$message, $sentCopy, $receivedCopy]
            : [$message, $receivedCopy, $sentCopy];
    }
}
