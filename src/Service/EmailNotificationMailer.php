<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\DateStyleEnum;
use App\Exception\EmailNotSentException;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes the e-mails to players and hands them straight to the mail server.
 * MailerInterface would first put them, address included, into the queue
 * (config/packages/messenger.yaml).
 */
final readonly class EmailNotificationMailer
{
    public function __construct(
        private TransportInterface $transport,
        private EmailNotificationLinks $links,
        private DateTimeFormatter $dateTimeFormatter,
        private TranslatorInterface $translator,
    ) {
    }

    /** @throws EmailNotSentException */
    public function sendConfirmation(UserEntity $user, string $address, DateTimeImmutable $since): void
    {
        $until = $since->modify(sprintf('+%d days', UserEmailEntity::CONFIRM_DAYS));

        $this->send((new TemplatedEmail())
            ->to($address)
            ->subject($this->translator->trans('email.subject.confirm'))
            ->textTemplate('emails/confirm_address.txt.twig')
            ->htmlTemplate('emails/confirm_address.html.twig')
            ->context([
                'username' => $user->username,
                'url' => $this->links->confirm($user, $since),
                // No browser converts an e-mail: the player's zone, and it says which.
                'until' => $this->dateTimeFormatter->format($until, DateStyleEnum::FULL, $user->timezone),
                'days' => UserEmailEntity::CONFIRM_DAYS,
            ]));
    }

    private function send(TemplatedEmail $email): void
    {
        try {
            $this->transport->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new EmailNotSentException((int) $e->getCode());
        }
    }
}
