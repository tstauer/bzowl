<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\MessageStatusEnum;
use App\Message\SendUnreadMessagesEmailMessage;
use App\MessageHandler\SendUnreadMessagesEmailMessageHandler;
use App\Service\MailServer;
use App\Service\MessageService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\TransportException as QueueException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Mime\Email;

/**
 * From a private message to the e-mail about it, against the real database.
 * Each test runs in a transaction that is rolled back on teardown.
 */
final class SendUnreadMessagesEmailDatabaseTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private EntityManagerInterface $entityManager;
    private UserEntity $writer;
    private UserEntity $player;
    /** @var list<Envelope> */
    private array $queued = [];

    protected function setUp(): void
    {
        self::bootKernel();
        self::getContainer()->set(MailServer::class, new MailServer('smtp://mail.test'));
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message, array $stamps = []): Envelope {
            return $this->queued[] = new Envelope($message, $stamps);
        });
        self::getContainer()->set('messenger.default_bus', $bus);
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->writer = $this->persistUser();
        $this->player = $this->persistUser();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAMessageToAPlayerWithEmailsOnIsQueuedForThirtyMinutes(): void
    {
        $this->turnOn($this->player);

        $this->write('Match on Saturday?');

        self::assertCount(1, $this->queued);
        self::assertEquals(new SendUnreadMessagesEmailMessage((int) $this->player->id), $this->queued[0]->getMessage());
        self::assertSame(30 * 60 * 1000, $this->queued[0]->last(DelayStamp::class)?->getDelay());
    }

    public function testNothingIsQueuedForAPlayerWithoutEmailsOrWithThemOff(): void
    {
        $this->write('No address');
        $this->turnOn($this->player)->onSince = null;
        $this->entityManager->flush();
        $this->write('Off');

        self::assertSame([], $this->queued);
    }

    /** The private message matters more than the e-mail about it. */
    public function testTheMessageIsSentEvenWhenNothingCanBeQueued(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        self::getContainer()->set(MailServer::class, new MailServer('smtp://mail.test'));
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new QueueException('full'));
        self::getContainer()->set('messenger.default_bus', $bus);
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->writer = $this->persistUser();
        $this->player = $this->persistUser();
        $this->turnOn($this->player);

        self::assertNotNull($this->write('Match on Saturday?')->id);
    }

    public function testTheEmailGoesOutOnceAndIsRemembered(): void
    {
        $this->turnOn($this->player);
        $message = $this->write('Match on Saturday?');
        self::mockTime('+31 minutes');

        $this->handle();
        $this->handle();

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame($this->writer->username . ': Match on Saturday?', $email->getSubject());
        self::assertNotNull($this->copyOf($message)->emailedAt);
        self::assertSame(MessageStatusEnum::UNREAD, $this->copyOf($message)->status);
    }

    /** Ten late match reports at once, ten queued entries, one e-mail. */
    public function testTenMessagesMakeOneEmail(): void
    {
        $this->turnOn($this->player);
        for ($i = 1; $i <= 10; ++$i) {
            $this->write('Message ' . $i);
        }
        self::assertCount(10, $this->queued);
        self::mockTime('+31 minutes');

        foreach ($this->queued as $ignored) {
            $this->handle();
        }

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertStringEndsWith('Message 1 and 9 more', (string) $email->getSubject());
    }

    public function testWhoReadItMeanwhileGetsNoEmail(): void
    {
        $this->turnOn($this->player);
        $message = $this->write('Match on Saturday?');
        self::getContainer()->get(MessageService::class)->markAsRead($this->player, $message);
        self::mockTime('+31 minutes');

        $this->handle();

        self::assertEmailCount(0);
    }

    /** The mail server is away: nothing is remembered, and the worker tries again in ten minutes. */
    public function testAMailServerThatDoesNotAnswerIsAskedAgain(): void
    {
        $this->breakTransport(new TransportException('Connection to "mail.test" failed for mine@example.org'));
        $this->turnOn($this->player);
        $message = $this->write('Match on Saturday?');
        self::mockTime('+31 minutes');

        try {
            $this->handle();
            self::fail('The worker has to hear of it.');
        } catch (RecoverableMessageHandlingException $e) {
            self::assertSame(600_000, $e->getRetryDelay());
            // The exception goes to the log and into the queue.
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                self::assertStringNotContainsString('mine@example.org', $cause->getMessage());
            }
        }
        self::assertNull($this->copyOf($message)->emailedAt);
    }

    /** "No such mailbox" stays so; asking again would only annoy that server. */
    public function testARefusalForGoodIsNotRepeated(): void
    {
        $this->breakTransport(new TransportException('550 no such mailbox', 550));
        $this->turnOn($this->player);
        $this->write('Match on Saturday?');
        self::mockTime('+31 minutes');

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $this->handle();
    }

    private function breakTransport(TransportException $exception): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willThrowException($exception);
        self::getContainer()->set('mailer.transports', $transport);
    }

    private function handle(): void
    {
        // As between two messages of a worker.
        $this->entityManager->clear();
        self::getContainer()->get(SendUnreadMessagesEmailMessageHandler::class)(new SendUnreadMessagesEmailMessage((int) $this->player->id));
    }

    private function write(string $subject): MessageEntity
    {
        $message = new MessageEntity();
        $message->subject = $subject;
        $message->submissionKey = bin2hex(random_bytes(16));
        $message->addressedUsers->add($this->player);

        return self::getContainer()->get(MessageService::class)->createMessage($this->writer, $message);
    }

    private function copyOf(MessageEntity $message): MessageRecipientEntity
    {
        $this->entityManager->clear();
        $copy = $this->entityManager->getRepository(MessageRecipientEntity::class)->findOneBy(['message' => $message->id, 'user' => $this->player->id]);
        self::assertNotNull($copy);

        return $copy;
    }

    private function turnOn(UserEntity $user): UserEmailEntity
    {
        $email = new UserEmailEntity($user);
        $email->address = 'mine@example.org';
        $email->onSince = new DateTimeImmutable('-1 day');
        $this->entityManager->persist($email);
        $this->entityManager->flush();

        return $email;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'unread' . bin2hex(random_bytes(5));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
