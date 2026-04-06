<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Event\TeamInvitationCreatedEvent;
use App\Subscriber\TeamInvitationNotificationSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class TeamInvitationNotificationSubscriberTest extends TestCase
{
    private function makeInvitation(): TeamInvitationEntity
    {
        $owner = new UserEntity();
        $owner->id = 1;
        $owner->username = 'captain';

        $team = new TeamEntity($owner);
        $team->name = 'Test Team';

        $invitedUser = new UserEntity();
        $invitedUser->id = 2;
        $invitedUser->username = 'newbie';

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->invitedUser = $invitedUser;
        $invitation->inviter = $owner;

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

        $subscriber = new TeamInvitationNotificationSubscriber($mailer);
        $subscriber->onInvitationCreated(new TeamInvitationCreatedEvent($invitation));
    }
}
