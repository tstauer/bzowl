<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Event\TeamMemberRemovedEvent;
use App\Repository\MessageRecipientRepository;
use App\Service\MessageService;
use App\Subscriber\TeamMemberNotificationSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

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

        $messageService = new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class));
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
}
