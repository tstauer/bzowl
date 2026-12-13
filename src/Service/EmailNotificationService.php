<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\MessageKindEnum;
use App\Exception\EmailNotSentException;
use App\Message\DeleteUnconfirmedEmailMessage;
use App\Repository\UserEmailRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * What a player decides about e-mails for private messages: opt-in, with an
 * address they confirmed (docs/domain/messaging.md). The log names the player,
 * never the address.
 */
final readonly class EmailNotificationService
{
    /** So the link has ended for sure when its address is deleted. */
    private const int MARGIN_SECONDS = 60;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserEmailRepository $userEmails,
        private ConfirmationLinkLimit $linkLimit,
        private EmailNotificationMailer $mailer,
        private MessageBusInterface $messageBus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function find(UserEntity $user): ?UserEmailEntity
    {
        return $this->userEmails->find($user->id);
    }

    /**
     * Sends a link to the address; e-mails start once the player opens it and
     * says yes. Stored only after the mail server took it, so the page never
     * speaks of a link that is not on its way.
     *
     * @param list<MessageKindEnum>|null $kinds null: as they are
     *
     * @return DateTimeImmutable|null null: sent; otherwise when the next link may go out
     *
     * @throws EmailNotSentException
     */
    public function sendLink(UserEntity $user, string $address, ?array $kinds = null): ?DateTimeImmutable
    {
        $next = $this->linkLimit->claim($user, $address);
        if ($next !== null) {
            return $next;
        }

        $now = $this->clock->now();
        $this->mailer->sendConfirmation($user, $address, $now);

        $email = $this->find($user) ?? new UserEmailEntity($user);
        $email->pendingAddress = $address;
        $email->pendingSince = $now;
        $email->kinds = $kinds ?? $email->kinds;
        $this->entityManager->persist($email);
        $this->entityManager->flush();
        $this->messageBus->dispatch(
            new DeleteUnconfirmedEmailMessage((int) $user->id, $now->getTimestamp()),
            [new DelayStamp((UserEmailEntity::CONFIRM_DAYS * 86400 + self::MARGIN_SECONDS) * 1000)],
        );

        $this->logger->info('Confirmation link sent to player {username}', ['username' => $user->username]);

        return null;
    }

    /** The player said yes on the page behind the link. */
    public function confirm(UserEmailEntity $email): void
    {
        $email->address = $email->pendingAddress;
        $email->dropPending();
        // With a new address the old messages stay as they were: e-mailed or not.
        $email->onSince ??= $this->clock->now();
        $this->entityManager->flush();

        $this->logger->info('Player {username} confirmed an e-mail address', ['username' => $email->user->username]);
    }

    /** Only messages from now on are e-mailed. */
    public function turnOn(UserEmailEntity $email): void
    {
        $email->onSince ??= $this->clock->now();
        $this->entityManager->flush();

        $this->logger->info('Player {username} turned e-mails on', ['username' => $email->user->username]);
    }

    /** The address stays, so turning on again takes one press; a new one not confirmed yet goes. */
    public function turnOff(UserEmailEntity $email): void
    {
        $email->onSince = null;
        $email->dropPending();
        $this->entityManager->flush();

        $this->logger->info('Player {username} turned e-mails off', ['username' => $email->user->username]);
    }

    /** What the player ticked; nothing is turned on or off. */
    public function save(): void
    {
        $this->entityManager->flush();
    }

    public function keepOldAddress(UserEmailEntity $email): void
    {
        $email->dropPending();
        $this->entityManager->flush();
    }

    public function remove(UserEmailEntity $email): void
    {
        $this->entityManager->remove($email);
        $this->entityManager->flush();

        $this->logger->info('Player {username} removed their e-mail address', ['username' => $email->user->username]);
    }
}
