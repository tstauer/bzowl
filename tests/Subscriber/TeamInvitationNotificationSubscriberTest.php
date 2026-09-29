<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Event\TeamInvitationCreatedEvent;
use App\Service\DateTimeFormatter;
use App\Subscriber\TeamInvitationNotificationSubscriber;
use DateTimeImmutable;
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

        $subscriber = new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter());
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

        $subscriber = new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter());
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($this->makeInvitation($recipientTimezone)));

        self::assertIsString($text);

        return $text;
    }
}
