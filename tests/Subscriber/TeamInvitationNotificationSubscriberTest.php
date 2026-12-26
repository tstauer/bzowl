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
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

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
        $invitation->createdAt = new DateTimeImmutable('2026-09-12T23:30:00Z');
        $invitation->expiresAt = new DateTimeImmutable('2026-09-26T23:30:00Z');

        return $invitation;
    }

    /**
     * E-mail goes only to players who asked for it, about every kind of
     * message alike (docs/domain/messaging.md), so an invitation sends none
     * of its own.
     */
    public function testAnInvitationIsAPrivateMessageAndNothingElse(): void
    {
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationCreated(new TeamInvitationCreatedEvent($this->makeInvitation()));

        $this->assertCount(1, $messages['all']());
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

        $subscriber = $this->subscriber($messageService);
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

        $subscriber = $this->subscriber($messageService);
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
            "Your invitation to newbie for Test Team expired after 14 days without an answer.\n\nYou can invite them again from their page:\nhttps://league.test/users/2/show",
            $message->content,
        );
    }

    /** An invitation keeps the days it was sent with when the rule changes. */
    public function testTheMessageNamesTheDaysThisInvitationWasOpen(): void
    {
        $invitation = $this->makeInvitation();
        $invitation->createdAt = new DateTimeImmutable('2026-09-19T23:30:00Z');
        $messages = $this->recordingMessages();

        $this->subscriber($messages['service'])->onInvitationExpired(new TeamInvitationExpiredEvent($invitation));

        $this->assertStringContainsString('expired after 7 days without an answer', $messages['all']()[0]->content);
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
        $this->assertSame('Your invitation to newbie for Test Team expired after 14 days without an answer.', $toInviter->content);
        $this->assertSame([$invitation->team->owner], $toCaptain->addressedUsers->toArray());
        $this->assertSame("member's invitation to newbie expired", $toCaptain->subject);
        $this->assertStringStartsWith("member's invitation to newbie for Test Team expired after 14 days without an answer.\n\nYou can invite them again", $toCaptain->content);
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
        $messageService = new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class));

        $subscriber = $this->subscriber($messageService);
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
            new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class)),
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
            'service' => new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class)),
            'all' => static function () use (&$persisted): array {
                return $persisted;
            },
        ];
    }

    private function subscriber(MessageService $messageService): TeamInvitationNotificationSubscriber
    {
        return new TeamInvitationNotificationSubscriber(new DateTimeFormatter(), $messageService, $this->urls());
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
                    default => self::fail(sprintf('Unexpected link to "%s".', $name)),
                };
            },
        );

        return new SiteUrlGenerator($urls, 'https://league.test');
    }
}
