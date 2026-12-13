<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\DeleteUnconfirmedEmailMessage;
use App\Repository\UserEmailRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Nobody confirmed the address within the days the link worked, so it goes:
 * it may be a stranger's. Confirmed meanwhile, or a newer link sent: nothing
 * to do.
 */
#[AsMessageHandler]
final readonly class DeleteUnconfirmedEmailMessageHandler
{
    public function __construct(
        private UserEmailRepository $userEmails,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(DeleteUnconfirmedEmailMessage $message): void
    {
        $email = $this->userEmails->find($message->userId);
        if ($email === null || $email->pendingSince?->getTimestamp() !== $message->since) {
            return;
        }

        $email->dropPending();
        if ($email->address === null) {
            $this->entityManager->remove($email);
        }
        $this->entityManager->flush();
    }
}
