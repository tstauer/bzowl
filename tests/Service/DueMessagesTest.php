<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageKindEnum;
use App\Enum\MessageStatusEnum;
use App\Enum\UserStatusEnum;
use App\Service\DueMessages;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Which private messages go into the next e-mail to a player (docs/domain/messaging.md). */
final class DueMessagesTest extends KernelTestCase
{
    private const string ON_SINCE = '2026-12-13 10:00';

    private EntityManagerInterface $entityManager;
    private UserEntity $player;
    private UserEntity $writer;
    private UserEmailEntity $email;

    protected function setUp(): void
    {
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->player = $this->persistUser();
        $this->writer = $this->persistUser();
        $this->email = new UserEmailEntity($this->player);
        $this->email->address = 'mine@example.org';
        $this->email->onSince = new DateTimeImmutable(self::ON_SINCE);
        $this->entityManager->persist($this->email);
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAMessageIsDueAfterThirtyMinutesUnread(): void
    {
        $this->message('Match on Saturday?', '12:00');

        self::assertSame([], $this->dueAt('12:29'));
        self::assertSame(['Match on Saturday?'], $this->dueAt('12:30'));
    }

    /** A game server back after an outage reports ten matches at once. */
    public function testEverythingThatWaitsGoesAlongInOneEmail(): void
    {
        $this->message('First', '12:00');
        $this->message('Second', '12:10');
        $this->message('Third', '12:29');

        self::assertSame(['First', 'Second', 'Third'], $this->dueAt('12:30'));
    }

    public function testWhatThePlayerReadOrDeletedIsNotDue(): void
    {
        $this->message('Read', '12:00')->status = MessageStatusEnum::READ;
        $this->message('Deleted', '12:00')->isDeleted = true;

        self::assertSame([], $this->dueAt('13:00'));
    }

    public function testNothingFromBeforeItWasTurnedOnIsDue(): void
    {
        $this->message('Old', '09:59');

        self::assertSame([], $this->dueAt('13:00'));
    }

    public function testNothingIsDueWhileItIsOffOrTheAccountCannotLogIn(): void
    {
        $this->message('Match on Saturday?', '12:00');

        $this->player->status = UserStatusEnum::LOGIN_DISABLED;
        self::assertSame([], $this->dueAt('13:00'));

        $this->player->status = UserStatusEnum::ACTIVE;
        $this->email->onSince = null;
        self::assertSame([], $this->dueAt('13:00'));
    }

    public function testOnlyTheKindsThePlayerTickedAreDue(): void
    {
        $this->message('To you', '12:00');
        $this->message('To your team', '12:00', toTeam: true);
        $this->message('From the website', '12:00', automatic: true);

        $due = [];
        foreach (MessageKindEnum::cases() as $kind) {
            $this->email->kinds = [$kind];
            $due[$kind->value] = $this->dueAt('13:00');
        }

        self::assertSame(['personal' => ['To you'], 'team' => ['To your team'], 'automatic' => ['From the website']], $due);
    }

    public function testNoSecondEmailAboutAConversationUntilThePlayerOpensIt(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $this->message('Re: Match', '13:00', answers: $first);
        $this->message('Another one', '13:00');

        self::assertSame(['Another one'], $this->dueAt('13:30'));

        $first->status = MessageStatusEnum::READ;
        self::assertSame(['Re: Match', 'Another one'], $this->dueAt('13:30'));
    }

    /** The page of the newest message shows the earlier ones; they stay unread on their own. */
    public function testOpeningALaterMessageOpensTheConversation(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $second = $this->message('Re: Match', '13:00', answers: $first);
        $second->status = MessageStatusEnum::READ;
        $this->message('Re: Re: Match', '14:00', answers: $second);

        self::assertSame(['Re: Re: Match'], $this->dueAt('14:30'));
    }

    public function testAnsweringOpensTheConversation(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $answer = $this->copy('Re: Match', '13:00', $this->player, $first, MessageFolderEnum::OUTBOX);
        $answer->status = MessageStatusEnum::READ;
        $this->message('Re: Re: Match', '14:00', answers: $answer);

        self::assertSame(['Re: Re: Match'], $this->dueAt('14:30'));
    }

    public function testDeletingTheMessageOpensTheConversationToo(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $first->isDeleted = true;
        $this->message('Re: Match', '13:00', answers: $first);

        self::assertSame(['Re: Match'], $this->dueAt('13:30'));
    }

    public function testOneReadMessageOfAnEmailWithSeveralIsEnough(): void
    {
        $first = $this->message('Match', '12:00');
        $second = $this->message('Re: Match', '12:10', answers: $first);
        $this->emailed($first, '12:30');
        $this->emailed($second, '12:30');
        $first->status = MessageStatusEnum::READ;
        $this->message('Re: Re: Match', '13:00', answers: $second);

        self::assertSame(['Re: Re: Match'], $this->dueAt('13:30'));
    }

    /** What was read before the newest e-mail does not open it again. */
    public function testTheNewestEmailSilencesTheConversationAgain(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $first->status = MessageStatusEnum::READ;
        $second = $this->message('Re: Match', '13:00', answers: $first);
        $this->emailed($second, '13:30');
        $this->message('Re: Re: Match', '14:00', answers: $second);

        self::assertSame([], $this->dueAt('14:30'));
    }

    /** Two others wrote in between; the player has no copy of that message. */
    public function testAMessageThePlayerNeverGotKeepsTheConversationTogether(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $between = $this->copy('Re: Match', '12:40', $this->persistUser(), $first);
        $this->message('Re: Re: Match', '13:00', answers: $between);

        self::assertSame([], $this->dueAt('13:30'));
    }

    /** Off for a while, then on again: an old unread e-mail must not silence the conversation for good. */
    public function testAnEmailFromBeforeItWasTurnedOnAgainDoesNotCount(): void
    {
        $first = $this->message('Match', '12:00');
        $this->emailed($first, '12:30');
        $this->email->onSince = new DateTimeImmutable('2026-12-13 13:00');
        $this->message('Re: Match', '14:00', answers: $first);

        self::assertSame(['Re: Match'], $this->dueAt('14:30'));
    }

    /** @return list<string> the subjects */
    private function dueAt(string $time): array
    {
        $this->entityManager->flush();

        return array_map(
            static fn(MessageRecipientEntity $copy): string => $copy->message->subject,
            new DueMessages(
                $this->entityManager->getRepository(MessageRecipientEntity::class),
                $this->entityManager->getRepository(MessageEntity::class),
            )->pick($this->email, new DateTimeImmutable('2026-12-13 ' . $time)),
        );
    }

    private function message(string $subject, string $time, ?MessageRecipientEntity $answers = null, bool $toTeam = false, bool $automatic = false): MessageRecipientEntity
    {
        $copy = $this->copy($subject, $time, $this->player, $answers);
        $copy->message->submissionKey = $automatic ? null : bin2hex(random_bytes(16));
        if ($toTeam) {
            $team = new TeamEntity($this->writer);
            $team->name = 'due-' . bin2hex(random_bytes(4));
            $this->entityManager->persist($team);
            $copy->message->addressedTeams->add($team);
        } else {
            $copy->message->addressedUsers->add($this->player);
        }

        return $copy;
    }

    private function copy(string $subject, string $time, UserEntity $holder, ?MessageRecipientEntity $answers, MessageFolderEnum $folder = MessageFolderEnum::INBOX): MessageRecipientEntity
    {
        $message = new MessageEntity();
        $message->sender = $this->writer;
        $message->subject = $subject;
        $message->submissionKey = bin2hex(random_bytes(16));
        $message->sentAt = new DateTimeImmutable('2026-12-13 ' . $time);
        $message->parent = $answers?->message;
        $copy = new MessageRecipientEntity();
        $copy->user = $holder;
        $copy->folder = $folder;
        $message->addRecipient($copy);
        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $copy;
    }

    private function emailed(MessageRecipientEntity $copy, string $time): void
    {
        $copy->emailedAt = new DateTimeImmutable('2026-12-13 ' . $time);
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'due' . bin2hex(random_bytes(5));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
