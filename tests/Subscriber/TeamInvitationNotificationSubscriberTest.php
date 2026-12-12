<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\UserStatusEnum;
use App\Event\TeamInvitationCreatedEvent;
use App\Event\TeamInvitationDeclinedEvent;
use App\Event\TeamInvitationExpiredEvent;
use App\Event\TeamInvitationWithdrawnEvent;
use App\Repository\MessageRecipientRepository;
use App\Service\DateTimeFormatter;
use App\Service\MessageService;
use App\Service\SiteUrlGenerator;
use App\Subscriber\TeamInvitationNotificationSubscriber;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

class TeamInvitationNotificationSubscriberTest extends TestCase
{
    private function makeInvitation(?string $recipientTimezone = null): TeamInvitationEntity
    {
        $owner = new UserEntity();
        $owner->id = 1;
        $owner->username = 'captain';

        $team = new TeamEntity($owner);
        $team->id = 7;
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

        $subscriber = new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter(), $this->unusedMessageService(), $this->urls(), 'smtp://mail.test');
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($invitation));
    }

    /**
     * Without a mail server an e-mail would only fail in the worker; the
     * private message goes out all the same (the user, 2026-12-12).
     */
    #[TestWith(['null://null'])]
    #[TestWith(['null://default'])]
    #[TestWith([''])]
    public function testWithoutAMailServerThereIsNoEmail(string $mailerDsn): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');
        $messages = $this->recordingMessages();

        new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter(), $messages['service'], $this->urls(), $mailerDsn)
            ->onInvitationCreated(new TeamInvitationCreatedEvent($this->makeInvitation()));

        $this->assertCount(1, $messages['all']());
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

        $subscriber = new TeamInvitationNotificationSubscriber($mailer, new DateTimeFormatter(), $this->unusedMessageService(), $this->urls(), 'smtp://mail.test');
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($this->makeInvitation($recipientTimezone)));

        self::assertIsString($text);

        return $text;
    }
    /**
     * The player answers on the team page, so the message leads there. The
     * captain sends it, so the player can ask them about the team.
     */
    /**
     * The inviter's note goes in the same message, as typed (design/daylight
     * README "Invitations: a note, ended invitations, a notice after sending").
     */
    public function testTheNoteGoesInTheSameMessage(): void
    {
        $invitation = $this->makeInvitation('Europe/Berlin');
        [$messageService, $persisted] = $this->recordingMessageService();

        $subscriber = new TeamInvitationNotificationSubscriber($this->createStub(MailerInterface::class), new DateTimeFormatter(), $messageService, $this->urls(), 'smtp://mail.test');
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($invitation, "We play Thursdays at 20:00.\nJoin us!"));

        $this->assertSame(
            "captain invited you to Test Team. The invitation expires on Sun, 27 Sep 2026, 01:30 UTC+2.\n\n"
            . "We play Thursdays at 20:00.\nJoin us!\n\n"
            . "To accept or decline, open the team page:\nhttps://league.test/teams/7/show#invitation",
            $persisted()->content,
        );
    }

    public function testAnInvitationSendsAPrivateMessageLinkingToTheInvitation(): void
    {
        $invitation = $this->makeInvitation('Europe/Berlin');
        [$messageService, $persisted] = $this->recordingMessageService();

        $subscriber = new TeamInvitationNotificationSubscriber($this->createStub(MailerInterface::class), new DateTimeFormatter(), $messageService, $this->urls(), 'smtp://mail.test');
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($invitation));

        $message = $persisted();
        $this->assertSame($invitation->inviter, $message->sender);
        $this->assertSame([$invitation->invitedUser], $message->addressedUsers->toArray());
        $this->assertSame('captain invited you to Test Team', $message->subject);
        $this->assertSame(
            "captain invited you to Test Team. The invitation expires on Sun, 27 Sep 2026, 01:30 UTC+2.\n\n"
            . "To accept or decline, open the team page:\nhttps://league.test/teams/7/show#invitation",
            $message->content,
        );
    }

    public function testTheEmailLeadsToTheInvitationToo(): void
    {
        $text = $this->sentText(null);

        $this->assertStringContainsString("Accept or decline the invitation on the team page:\nhttps://league.test/teams/7/show#invitation", $text);
        $this->assertStringNotContainsString('dashboard', $text);
    }

    /**
     * The inviter learns that the player said no (the user, 2026-11-07). The
     * player sends it, so the inviter can answer them.
     */
    public function testADeclineTellsTheInviter(): void
    {
        $invitation = $this->makeInvitation();
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationDeclined(new TeamInvitationDeclinedEvent($invitation));

        $this->assertCount(1, $messages['all']());
        $message = $messages['all']()[0];
        $this->assertSame($invitation->invitedUser, $message->sender);
        $this->assertSame([$invitation->inviter], $message->addressedUsers->toArray());
        $this->assertSame('newbie declined your invitation to Test Team', $message->subject);
        $this->assertSame('newbie declined your invitation to Test Team.', $message->content);
    }

    /** Someone else invited: the captain hears of it too (design/daylight). */
    public function testADeclineAlsoTellsTheCaptainWhenSomeoneElseInvited(): void
    {
        $invitation = $this->makeInvitation();
        $member = new UserEntity();
        $member->id = 3;
        $member->username = 'member';
        $invitation->inviter = $member;
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationDeclined(new TeamInvitationDeclinedEvent($invitation));

        [$toInviter, $toCaptain] = $messages['all']();
        $this->assertSame([$member], $toInviter->addressedUsers->toArray());
        $this->assertSame([$invitation->team->owner], $toCaptain->addressedUsers->toArray());
        $this->assertSame("newbie declined member's invitation to Test Team", $toCaptain->subject);
    }

    /** The league tells the inviter; nobody acted, so it comes from no person (the user, 2026-12-12). */
    public function testAnExpiredInvitationTellsTheInviter(): void
    {
        $invitation = $this->makeInvitation();
        $invitation->inviter->team = $invitation->team;
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationExpired(new TeamInvitationExpiredEvent($invitation));

        $this->assertCount(1, $messages['all']());
        $message = $messages['all']()[0];
        $this->assertNull($message->sender);
        $this->assertSame([$invitation->inviter], $message->addressedUsers->toArray());
        $this->assertSame('Your invitation to newbie expired', $message->subject);
        $this->assertSame(
            "Your invitation to newbie for Test Team expired after 7 days without an answer.\n\nYou can invite them again from their page:\nhttps://league.test/users/2/show",
            $message->content,
        );
    }

    /** The captain hears of it too; who left the team cannot invite for it again. */
    public function testAnExpiredInvitationAlsoTellsTheCaptainWhenSomeoneElseInvited(): void
    {
        $invitation = $this->makeInvitation();
        $invitation->team->owner->team = $invitation->team;
        $member = new UserEntity();
        $member->id = 3;
        $member->username = 'member';
        $invitation->inviter = $member;
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationExpired(new TeamInvitationExpiredEvent($invitation));

        [$toInviter, $toCaptain] = $messages['all']();
        $this->assertSame([$member], $toInviter->addressedUsers->toArray());
        $this->assertSame('Your invitation to newbie for Test Team expired after 7 days without an answer.', $toInviter->content);
        $this->assertSame([$invitation->team->owner], $toCaptain->addressedUsers->toArray());
        $this->assertSame("member's invitation to newbie expired", $toCaptain->subject);
        $this->assertStringStartsWith("member's invitation to newbie for Test Team expired after 7 days without an answer.\n\nYou can invite them again", $toCaptain->content);
    }

    /** A player whose account was disabled meanwhile cannot be invited (TeamInvitationGuard). */
    public function testAnExpiredInvitationToADisabledPlayerOffersNoNewOne(): void
    {
        $invitation = $this->makeInvitation();
        $invitation->inviter->team = $invitation->team;
        $invitation->invitedUser->status = UserStatusEnum::LOGIN_DISABLED;
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationExpired(new TeamInvitationExpiredEvent($invitation));

        $this->assertStringNotContainsString('invite them again', $messages['all']()[0]->content);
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

        $subscriber = new TeamInvitationNotificationSubscriber($this->createStub(MailerInterface::class), new DateTimeFormatter(), $messageService, $this->urls(), 'smtp://mail.test');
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

    /** @return array{MessageService, callable(): MessageEntity} */
    private function recordingMessageService(): array
    {
        $persisted = null;
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted ??= $entity;
        });

        return [
            new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class)),
            function () use (&$persisted): MessageEntity {
                $this->assertInstanceOf(MessageEntity::class, $persisted);

                return $persisted;
            },
        ];
    }

    /** @return array{service: MessageService, all: callable(): list<MessageEntity>} */
    private function recordingMessages(): array
    {
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            if ($entity instanceof MessageEntity) {
                $persisted[] = $entity;
            }
        });

        return [
            'service' => new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class)),
            'all' => static function () use (&$persisted): array {
                return $persisted;
            },
        ];
    }

    private function subscriber(MessageService $messageService): TeamInvitationNotificationSubscriber
    {
        return new TeamInvitationNotificationSubscriber($this->createStub(MailerInterface::class), new DateTimeFormatter(), $messageService, $this->urls(), 'smtp://mail.test');
    }

    private function urls(): SiteUrlGenerator
    {
        $urls = $this->createStub(RouterInterface::class);
        $urls->method('getContext')->willReturn(new RequestContext());
        $urls->method('generate')->willReturnCallback(
            static function (string $name, array $parameters, int $type): string {
                self::assertSame(UrlGeneratorInterface::ABSOLUTE_URL, $type);

                return match ([$name, $parameters]) {
                    ['app_team_show', ['id' => 7, '_fragment' => 'invitation']] => 'https://league.test/teams/7/show#invitation',
                    ['app_user_show', ['id' => 2]] => 'https://league.test/users/2/show',
                };
            },
        );

        return new SiteUrlGenerator($urls, 'https://league.test');
    }

    private function unusedMessageService(): MessageService
    {
        return new MessageService($this->createStub(EntityManagerInterface::class), $this->createStub(MessageRecipientRepository::class));
    }
}
