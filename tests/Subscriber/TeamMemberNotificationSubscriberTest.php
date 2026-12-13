<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Event\TeamCaptainChangedEvent;
use App\Event\TeamMemberRemovedEvent;
use App\Repository\MessageRecipientRepository;
use App\Service\MessageService;
use App\Subscriber\TeamMemberNotificationSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class TeamMemberNotificationSubscriberTest extends TestCase
{
    public function testMessagesTheRemovedMember(): void
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $captain->username = 'captain';

        $team = new TeamEntity($captain);
        $team->name = 'Test Team';

        $member = new UserEntity();
        $member->id = 2;
        $member->username = 'newbie';

        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted = $entity;
            });

        $messageService = new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class));
        $subscriber = new TeamMemberNotificationSubscriber($messageService);
        $subscriber->onMemberRemoved(new TeamMemberRemovedEvent($team, $member, $captain));

        $this->assertInstanceOf(MessageEntity::class, $persisted);
        $this->assertSame($captain, $persisted->sender);
        $this->assertSame([$member], $persisted->addressedUsers->toArray());
        $this->assertStringContainsString('Test Team', $persisted->subject);
        $this->assertStringContainsString('captain', $persisted->content);

        $inbox = $persisted->recipients->filter(
            static fn($recipient): bool => $recipient->folder === MessageFolderEnum::INBOX
        );
        $this->assertCount(1, $inbox, 'Only the removed member gets an inbox copy');
        $this->assertSame($member, $inbox->first()->user);
    }

    public function testCaptainHandoverMessagesTheNewCaptainOnly(): void
    {
        [$team, $captain, $member] = $this->buildTeamWithCaptainAndMember();

        $persisted = $this->dispatchCaptainChanged(new TeamCaptainChangedEvent($team, $member, $captain, $captain));

        $this->assertInstanceOf(MessageEntity::class, $persisted);
        $this->assertSame($captain, $persisted->sender);
        $this->assertSame([$member], $persisted->addressedUsers->toArray());
        $this->assertSame('New captain of Test Team', $persisted->subject);
        $this->assertSame('captain made newbie captain of the team Test Team.', $persisted->content);
    }

    public function testCaptainChangeByAnAdminMessagesBothCaptains(): void
    {
        [$team, $captain, $member] = $this->buildTeamWithCaptainAndMember();
        $admin = new UserEntity();
        $admin->id = 3;
        $admin->username = 'admin';

        $persisted = $this->dispatchCaptainChanged(new TeamCaptainChangedEvent($team, $member, $captain, $admin));

        $this->assertInstanceOf(MessageEntity::class, $persisted);
        $this->assertSame($admin, $persisted->sender);
        $this->assertSame([$member, $captain], $persisted->addressedUsers->toArray());
    }

    public function testMemberWhoMadeThemselvesCaptainMessagesThePreviousCaptain(): void
    {
        [$team, $captain, $member] = $this->buildTeamWithCaptainAndMember();

        $persisted = $this->dispatchCaptainChanged(new TeamCaptainChangedEvent($team, $member, $captain, $member));

        $this->assertInstanceOf(MessageEntity::class, $persisted);
        $this->assertSame($member, $persisted->sender);
        $this->assertSame([$captain], $persisted->addressedUsers->toArray());
    }

    public function testNoMessageWhenNobodyButTheActorIsInvolved(): void
    {
        [$team, $captain] = $this->buildTeamWithCaptainAndMember();

        $this->assertNull($this->dispatchCaptainChanged(new TeamCaptainChangedEvent($team, $captain, $captain, $captain)));
    }

    /**
     * @return array{TeamEntity, UserEntity, UserEntity}
     */
    private function buildTeamWithCaptainAndMember(): array
    {
        $captain = new UserEntity();
        $captain->id = 1;
        $captain->username = 'captain';

        $team = new TeamEntity($captain);
        $team->name = 'Test Team';

        $member = new UserEntity();
        $member->id = 2;
        $member->username = 'newbie';

        return [$team, $captain, $member];
    }

    private function dispatchCaptainChanged(TeamCaptainChangedEvent $event): ?MessageEntity
    {
        $persisted = null;
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted = $entity;
            });

        $messageService = new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class));
        $subscriber = new TeamMemberNotificationSubscriber($messageService);
        $subscriber->onCaptainChanged($event);

        return $persisted;
    }
}
