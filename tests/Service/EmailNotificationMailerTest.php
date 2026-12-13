<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Exception\EmailNotSentException;
use App\Service\EmailNotificationMailer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;

/** The e-mail about unread private messages: sender and subject, never the text (the user, 2026-12-13). */
final class EmailNotificationMailerTest extends KernelTestCase
{
    private UserEntity $player;

    protected function setUp(): void
    {
        $this->player = new UserEntity();
        $this->player->id = 7;
        $this->player->username = 'player1';
    }

    public function testOneMessageIsInTheSubjectAndLeadsToIt(): void
    {
        $email = $this->send([$this->copy(41, 'player2', 'Match on Saturday?')]);

        self::assertSame('mine@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('player2: Match on Saturday?', $email->getSubject());
        foreach ([(string) $email->getTextBody(), (string) $email->getHtmlBody()] as $body) {
            self::assertStringContainsString('Open it on the website to read and reply. You cannot reply by e-mail.', $body);
            self::assertStringContainsString('You get no more e-mails about this conversation until you open it.', $body);
            self::assertStringContainsString('http://localhost/messages/41/show', $body);
            self::assertStringContainsString('http://localhost/email-notifications/turn-off/7?', $body);
            self::assertMatchesRegularExpression('~http://localhost/email-notifications(\s|"|$)~', $body);
            self::assertStringNotContainsString('The text stays on the website', $body);
        }
    }

    public function testSeveralMessagesAreListedWithSenderAndSubject(): void
    {
        $email = $this->send([
            $this->copy(41, 'player2', 'Match on Saturday?'),
            $this->copy(42, 'captain7', 'Tonight?', toTeam: true),
            $this->copy(43, null, 'Match report refused'),
        ]);

        self::assertSame('player2: Match on Saturday? and 2 more', $email->getSubject());
        $text = (string) $email->getTextBody();
        self::assertStringContainsString("player2\nMatch on Saturday?\nhttp://localhost/messages/41/show", $text);
        self::assertStringContainsString("captain7 to your team\nTonight?\nhttp://localhost/messages/42/show", $text);
        self::assertStringContainsString("BZOWL\nMatch report refused\nhttp://localhost/messages/43/show", $text);
        self::assertStringContainsString('You get no more e-mails about these conversations until you open them.', $text);
        self::assertStringContainsString('<strong>captain7</strong> to your team', (string) $email->getHtmlBody());
        self::assertStringContainsString('http://localhost/messages"', (string) $email->getHtmlBody());
    }

    /** Whatever the form lets through: the mail library names the address in its error. */
    public function testAnAddressThatCannotBeWrittenIsRefusedForGoodAndNotNamed(): void
    {
        $mailer = static::getContainer()->get(EmailNotificationMailer::class);

        try {
            $mailer->sendConfirmation($this->player, 'max.@example.org', new \DateTimeImmutable());
            self::fail('Nothing can be sent there.');
        } catch (EmailNotSentException $e) {
            self::assertTrue($e->isFinal());
            self::assertStringNotContainsString('example.org', (string) $e);
            self::assertNull($e->getPrevious());
        }
    }

    public function testNobodyCanReplyToTheWebsite(): void
    {
        $email = $this->send([$this->copy(43, null, 'Match report refused')]);

        self::assertSame('BZOWL: Match report refused', $email->getSubject());
        self::assertStringNotContainsString('reply', (string) $email->getTextBody());
    }

    public function testNamesAndSubjectsAreTextInTheHtml(): void
    {
        $html = (string) $this->send([
            $this->copy(41, '<b>x', '<img src=x>'),
            $this->copy(42, 'player2', "two\r\nBcc: stranger@example.org"),
        ])->getHtmlBody();

        self::assertStringNotContainsString('<b>x', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    /** A line break in a subject must not start a header of its own. */
    public function testASubjectCannotAddHeaders(): void
    {
        $email = $this->send([$this->copy(41, 'player2', "two\r\nBcc: stranger@example.org")]);

        self::assertCount(1, $email->getTo());
        self::assertSame([], $email->getBcc());
        self::assertSame('player2: two Bcc: stranger@example.org', $email->getSubject());
    }

    /** RFC 8058: the mail program's own button turns e-mails off. */
    public function testTheMailProgramCanTurnItOff(): void
    {
        $headers = $this->send([$this->copy(41, 'player2', 'Match on Saturday?')])->getHeaders();

        self::assertMatchesRegularExpression('~^<http://localhost/email-notifications/turn-off/7\?_hash=[^>]+>$~', (string) $headers->get('List-Unsubscribe')?->getBodyAsString());
        self::assertSame('List-Unsubscribe=One-Click', $headers->get('List-Unsubscribe-Post')?->getBodyAsString());
    }

    /** @param list<MessageRecipientEntity> $copies */
    private function send(array $copies): Email
    {
        $address = new UserEmailEntity($this->player);
        $address->address = 'mine@example.org';
        self::getContainer()->get(EmailNotificationMailer::class)->sendUnread($address, $copies);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function copy(int $id, ?string $sender, string $subject, bool $toTeam = false): MessageRecipientEntity
    {
        $message = new MessageEntity();
        $message->id = $id;
        $message->subject = $subject;
        $message->content = 'The text stays on the website.';
        if ($sender !== null) {
            $message->sender = new UserEntity();
            $message->sender->username = $sender;
            $message->submissionKey = 'written by a person';
        }
        if ($toTeam) {
            $message->addressedTeams->add(new TeamEntity($this->player));
        } else {
            $message->addressedUsers->add($this->player);
        }
        $copy = new MessageRecipientEntity();
        $copy->user = $this->player;
        $message->addRecipient($copy);

        return $copy;
    }
}
