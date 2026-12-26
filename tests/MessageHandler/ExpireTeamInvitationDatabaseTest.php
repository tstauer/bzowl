<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Event\TeamInvitationCreatedEvent;
use App\Message\ExpireTeamInvitationMessage;
use App\MessageHandler\ExpireTeamInvitationMessageHandler;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * An invitation nobody answered: a message for the day it expires goes to the
 * worker with the invitation, and the league then tells the inviter
 * (docs/domain/teams.md). Each test runs in a transaction that is rolled back.
 */
final class ExpireTeamInvitationDatabaseTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testANewInvitationSendsTheWorkerAMessageForWhenItExpired(): void
    {
        $invitation = $this->invitation('+14 days');

        self::getContainer()->get(EventDispatcherInterface::class)->dispatch(new TeamInvitationCreatedEvent($invitation));

        // The transport hides a message until its time, so look at its table.
        $times = $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT available_at FROM messenger_messages WHERE body LIKE ?',
            ['%ExpireTeamInvitationMessage%'],
        );
        self::assertCount(1, $times);
        $availableAt = new DateTimeImmutable($times[0], new DateTimeZone('UTC'));
        self::assertGreaterThan($invitation->expiresAt, $availableAt, 'after it expired, not just before');
        self::assertLessThan($invitation->expiresAt->modify('+5 minutes'), $availableAt);
    }

    public function testTheInviterHearsOfAnInvitationNobodyAnswered(): void
    {
        $invitation = $this->invitation('-1 minute');

        $this->expire($invitation->id);

        $messages = $this->messagesTo($invitation->inviter);
        self::assertCount(1, $messages);
        self::assertNull($messages[0]->sender);
        self::assertSame(sprintf('Your invitation to %s expired', $invitation->invitedUser->username), $messages[0]->subject);
    }

    #[DataProvider('answers')]
    public function testAnAnsweredInvitationSaysNothing(InvitationStatusEnum $status): void
    {
        $invitation = $this->invitation('-1 minute');
        $invitation->status = $status;
        $this->entityManager->flush();

        $this->expire($invitation->id);

        self::assertSame([], $this->messagesTo($invitation->inviter));
    }

    /** @return iterable<string, array{InvitationStatusEnum}> */
    public static function answers(): iterable
    {
        yield 'accepted' => [InvitationStatusEnum::ACCEPTED];
        yield 'declined' => [InvitationStatusEnum::DECLINED];
        yield 'revoked' => [InvitationStatusEnum::REVOKED];
    }

    /** Deactivating the team deletes its open invitations. */
    public function testADeletedInvitationSaysNothing(): void
    {
        $invitation = $this->invitation('-1 minute');
        $id = $invitation->id;
        $this->entityManager->remove($invitation);
        $this->entityManager->flush();

        $this->expire($id);

        self::assertSame([], $this->messagesTo($invitation->inviter));
    }

    private function expire(int $invitationId): void
    {
        self::getContainer()->get(ExpireTeamInvitationMessageHandler::class)(new ExpireTeamInvitationMessage($invitationId));
    }

    /** @return list<MessageEntity> */
    private function messagesTo(UserEntity $user): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('m')->from(MessageEntity::class, 'm')->join('m.recipients', 'r')
            ->where('r.user = :user')->setParameter('user', $user)
            ->getQuery()->getResult();
    }

    private function invitation(string $expires): TeamInvitationEntity
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'expire-test-' . bin2hex(random_bytes(6));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $captain;
        $invitation->invitedUser = $this->persistUser();
        $invitation->expiresAt = new DateTimeImmutable($expires);
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'expire-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
