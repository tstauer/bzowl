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
 * Cancel link on the shared message form template (create.html.twig).
 *
 * The compose and the reply route render the same template; the only
 * difference is the cancel target. Each render context gets its own test so
 * neither branch of the conditional can regress unnoticed (the pre-fix
 * cancel link pointed at the team list instead of the message area).
 */
final class MessageCreatePageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // The browser reboots the kernel (and with it the DBAL connection)
        // between requests by default, which would kill the open transaction;
        // one shared kernel keeps the data written below visible to the
        // client requests and rolled back wholesale on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        // Roll back on teardown: the message created here must not pollute the
        // fixture data other tests discover (same pattern as MatchRepositoryTest).
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testCancelOnComposeReturnsToTheInbox(): void
    {
        $this->logInAsFixturePersona('player');

        $crawler = $this->client->request('GET', '/messages/create');

        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--secondary');
        self::assertCount(1, $cancelLink);
        self::assertSame('/messages', $cancelLink->attr('href'));
    }

    public function testCancelOnReplyReturnsToTheOriginalMessage(): void
    {
        $userRepository = static::getContainer()->get(UserRepository::class);
        $player = $userRepository->findOneBy(['username' => 'player']);
        self::assertNotNull($player, 'The test database must contain the fixture persona "player" (DefaultUsersStory).');
        $player2 = $userRepository->findOneBy(['username' => 'player2']);
        self::assertNotNull($player2, 'The test database must contain the fixture persona "player2" (DefaultUsersStory).');

        $message = $this->persistIncomingMessageFrom($player2, $player);

        $this->logInAsFixturePersona('player');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        // Reaching the reply form at all proves the voter wiring: the show
        // page the cancel link targets sits behind the same MESSAGE_VIEW grant
        // that admitted us here, so following the link can never hit a 403.
        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--secondary');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/messages/%d/show', $message->id), $cancelLink->attr('href'));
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

    /**
     * Persists a single-recipient message directly (MessageService is bypassed
     * in tests); the inbox row is what the MessageVoter recipient check — and
     * therefore the reply route — relies on.
     */
    private function persistIncomingMessageFrom(UserEntity $sender, UserEntity $recipient): MessageEntity
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Cancel link page test';
        $message->content = 'Original message the reply form is opened from.';
        $message->addressedUsers->add($recipient);

        $inboxCopy = new MessageRecipientEntity();
        $inboxCopy->user = $recipient;
        $inboxCopy->folder = MessageFolderEnum::INBOX;
        $inboxCopy->status = MessageStatusEnum::READ;
        $message->addRecipient($inboxCopy);

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }
}
