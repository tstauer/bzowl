<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Entity\MessageRecipientEntity;
use App\Enum\MessageFolderEnum;
use App\Event\MessageCreatedEvent;
use App\Message\SendUnreadMessagesEmailMessage;
use App\Repository\UserEmailRepository;
use App\Service\DueMessages;
use App\Service\MailServer;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Queues a look at each player's unread messages for the moment a new one has
 * waited long enough (DueMessages). It waits in the transport, so nothing has
 * to search for unread messages.
 */
final readonly class UnreadMessageEmailSubscriber
{
    public function __construct(
        private MailServer $mailServer,
        private UserEmailRepository $userEmails,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function onMessageCreated(MessageCreatedEvent $event): void
    {
        if (!$this->mailServer->isConfigured()) {
            return;
        }

        $players = $event->message->recipients
            ->filter(static fn(MessageRecipientEntity $copy): bool => $copy->folder === MessageFolderEnum::INBOX)
            ->map(static fn(MessageRecipientEntity $copy): int => (int) $copy->user->id)
            ->getValues();

        foreach ($this->userEmails->findIdsOfPlayersWithEmailsOn($players) as $userId) {
            try {
                $this->messageBus->dispatch(
                    new SendUnreadMessagesEmailMessage($userId),
                    [new DelayStamp(DueMessages::WAIT_MINUTES * 60 * 1000)],
                );
            } catch (ExceptionInterface $e) {
                // The private message is stored; without the e-mail it still waits on the website.
                $this->logger->error('No e-mail will tell player {userId} of message {messageId}', [
                    'userId' => $userId,
                    'messageId' => $event->message->id,
                    'exception' => $e,
                ]);
            }
        }
    }
}
