<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\UserEmailEntity;
use App\Exception\EmailNotSentException;
use App\Message\SendUnreadMessagesEmailMessage;
use App\Service\DueMessages;
use App\Service\EmailNotificationMailer;
use App\Service\MailServer;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Tells a player of their unread messages in one e-mail, if any are due now.
 * The messages are marked only after the mail server took the e-mail. If the
 * worker dies in between, the e-mail comes twice: better than never.
 */
#[AsMessageHandler]
final readonly class SendUnreadMessagesEmailMessageHandler
{
    /** Retried until the server answers or the player read everything; each time what is due is decided anew. */
    private const int RETRY_MINUTES = 10;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailServer $mailServer,
        private DueMessages $dueMessages,
        private EmailNotificationMailer $mailer,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SendUnreadMessagesEmailMessage $message): void
    {
        if (!$this->mailServer->isConfigured()) {
            return;
        }

        $failure = $this->entityManager->wrapInTransaction(function () use ($message): ?EmailNotSentException {
            // A second worker with another message for the same player waits
            // here, and then finds these messages marked.
            $email = $this->entityManager->find(UserEmailEntity::class, $message->userId, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();
            $copies = $email === null ? [] : $this->dueMessages->pick($email, $now);
            if ($copies === []) {
                return null;
            }

            try {
                $this->mailer->sendUnread($email, $copies);
            } catch (EmailNotSentException $e) {
                // Thrown after the transaction: Doctrine closes the entity manager when it throws.
                return $e;
            }
            foreach ($copies as $copy) {
                $copy->emailedAt = $now;
            }
            $this->logger->info('E-mail about {count} unread messages sent to player {userId}', [
                'count' => \count($copies),
                'userId' => $message->userId,
            ]);

            return null;
        });

        if ($failure?->isFinal()) {
            throw new UnrecoverableMessageHandlingException($failure->getMessage(), $failure->getCode(), $failure);
        }
        if ($failure !== null) {
            throw new RecoverableMessageHandlingException($failure->getMessage(), $failure->getCode(), $failure, self::RETRY_MINUTES * 60 * 1000);
        }
    }
}
