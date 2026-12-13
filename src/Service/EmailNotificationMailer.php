<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MessageRecipientEntity;
use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\DateStyleEnum;
use App\Enum\MessageKindEnum;
use App\Exception\EmailNotSentException;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Lazy;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes the e-mails to players and hands them straight to the mail server.
 * MailerInterface would first put them, address included, into the queue
 * (config/packages/messenger.yaml).
 */
final readonly class EmailNotificationMailer
{
    public function __construct(
        // Lazy: without a mail server it cannot even be built.
        #[Lazy(TransportInterface::class)]
        private TransportInterface $transport,
        private EmailNotificationLinks $links,
        private SiteUrlGenerator $siteUrls,
        private DateTimeFormatter $dateTimeFormatter,
        private TranslatorInterface $translator,
    ) {
    }

    /** @throws EmailNotSentException */
    public function sendConfirmation(UserEntity $user, string $address, DateTimeImmutable $since): void
    {
        $until = $since->modify(sprintf('+%d days', UserEmailEntity::CONFIRM_DAYS));

        $this->send((new TemplatedEmail())
            ->to($this->recipient($address))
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

    /**
     * Sender and subject of each message, never its text (the user, 2026-12-13).
     *
     * @param non-empty-list<MessageRecipientEntity> $copies oldest first
     *
     * @throws EmailNotSentException
     */
    public function sendUnread(UserEmailEntity $address, array $copies): void
    {
        $messages = array_map(fn(MessageRecipientEntity $copy): array => [
            'sender' => $copy->message->sender->username ?? $this->translator->trans('common.label.site_name'),
            'subject' => $this->oneLine($copy->message->subject),
            'toTeam' => $copy->message->kindFor($address->user) === MessageKindEnum::TEAM,
            'canReply' => $copy->message->sender !== null,
            'url' => $this->siteUrls->generate('app_message_show', ['id' => $copy->message->id]),
        ], $copies);
        $turnOff = $this->links->turnOff($address->user);

        $email = (new TemplatedEmail())
            ->to($this->recipient((string) $address->address))
            ->subject($this->translator->trans('email.subject.unread', [
                'sender' => $messages[0]['sender'],
                'subject' => $messages[0]['subject'],
                'more' => \count($messages) - 1,
            ]))
            ->textTemplate('emails/unread_messages.txt.twig')
            ->htmlTemplate('emails/unread_messages.html.twig')
            ->context([
                'messages' => $messages,
                'inbox' => $this->siteUrls->generate('app_message_list'),
                'turnOff' => $turnOff,
                'settings' => $this->siteUrls->generate('app_email_notifications'),
            ]);
        // The mail program's own button for it: https://www.rfc-editor.org/rfc/rfc8058
        $email->getHeaders()
            ->addTextHeader('List-Unsubscribe', sprintf('<%s>', $turnOff))
            ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

        $this->send($email);
    }

    /** A subject comes from a person; a line break in it would end the header. */
    private function oneLine(string $subject): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $subject));
    }

    /** @throws EmailNotSentException */
    private function recipient(string $address): Address
    {
        try {
            return new Address($address);
        } catch (RfcComplianceException) {
            // Its message names the address. 553: "mailbox name not allowed".
            throw new EmailNotSentException(553);
        }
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
