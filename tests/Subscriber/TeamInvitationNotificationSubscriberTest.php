<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Event\TeamInvitationCreatedEvent;
use App\Event\TeamInvitationWithdrawnEvent;
use App\Repository\MessageRecipientRepository;
use App\Service\DateTimeFormatter;
use App\Service\MessageService;
use App\Subscriber\TeamInvitationNotificationSubscriber;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class TeamInvitationNotificationSubscriberTest extends TestCase
{
    private function makeInvitation(?string $recipientTimezone = null): TeamInvitationEntity
    {
        $owner = new UserEntity();
        $owner->id = 1;
        $owner->username = 'captain';

        $team = new TeamEntity($owner);
        $team->name = 'Test Team';

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;
        $invitedUser->username = 'newbie';
        $invitedUser->timezone = $recipientTimezone;

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->invitedUser = $invitedUser;
        $invitation->inviter = $owner;
        $invitation->expiresAt = new DateTimeImmutable('2026-09-26T23:30:00Z');

        return $invitation;
    }

    public function testSendsEmailOnInvitationCreated(): void
    {
        $invitation = $this->makeInvitation();

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())
            ->method('send')
            ->with($this->callback(function (Email $email) {
                $this->assertStringContainsString('newbie', $email->getTo()[0]->getAddress());
                $this->assertStringContainsString('Test Team', $email->getSubject());

                return true;
            }));

        $subscriber = new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter(), $this->unusedMessageService());
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($invitation));
    }

    /**
     * No browser converts an email, so the expiry is written in the recipient's
     * profile zone – and always says which zone that is.
     */
    public function testExpiryIsInTheRecipientsZoneWithTheZoneSpelledOut(): void
    {
        self::assertStringContainsString('Expires: Sun, 27 Sep 2026, 01:30 UTC+2', $this->sentText('Europe/Berlin'));
    }

    public function testExpiryFallsBackToLabelledUtcWithoutAProfileZone(): void
    {
        self::assertStringContainsString('Expires: Sat, 26 Sep 2026, 23:30 UTC', $this->sentText(null));
    }

    private function sentText(?string $recipientTimezone): string
    {
        $text = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())
            ->method('send')
            ->with($this->callback(function (Email $email) use (&$text): bool {
                $text = $email->getTextBody();

                return true;
            }));

        $subscriber = new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter(), $this->unusedMessageService());
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($this->makeInvitation($recipientTimezone)));

        self::assertIsString($text);

        return $text;
    }
    /**
     * The team was deactivated while the player was accepting. The inviter
     * sends the private message, so the player can ask them about it.
     */
    public function testMessagesThePlayerWhenTheInvitationWasWithdrawn(): void
    {
        $invitation = $this->makeInvitation();

        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted = $entity;
            });
        $messageService = new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class));

        $subscriber = new TeamInvitationNotificationSubscriber($this->createStub(MailerInterface::class), new DateTimeFormatter(), $messageService);
        $subscriber->onInvitationWithdrawn(new TeamInvitationWithdrawnEvent($invitation));

        $this->assertInstanceOf(MessageEntity::class, $persisted);
        $this->assertSame($invitation->inviter, $persisted->sender);
        $this->assertSame([$invitation->invitedUser], $persisted->addressedUsers->toArray());
        $this->assertSame('Test Team was deactivated', $persisted->subject);
        $this->assertSame(
            'Test Team has been deactivated, so you could not join it. It no longer plays in the league. You can join another team or start your own.',
            $persisted->content,
        );
        $inbox = $persisted->recipients->filter(
            static fn($recipient): bool => $recipient->folder === MessageFolderEnum::INBOX
        );
        $this->assertCount(1, $inbox, 'only the player gets an inbox copy');
    }

    private function unusedMessageService(): MessageService
    {
        return new MessageService($this->createStub(EntityManagerInterface::class), $this->createStub(MessageRecipientRepository::class));
    }
}
