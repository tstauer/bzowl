<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Service\EmailNotificationLinks;
use DateTimeImmutable;

/** The link at the end of every e-mail turns them off without a login. */
final class EmailTurnOffPageTest extends EmailNotificationsTestCase
{
    /** Mail programs open links on their own. */
    public function testOpeningTheLinkChangesNothingTheButtonTurnsItOff(): void
    {
        $player = $this->playerWithEmail();

        $this->client->request('GET', $this->linkFor($player));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.page-lede', $player->username . ' gets e-mails about unread private messages at this address.');
        // Somebody may have forwarded the e-mail.
        self::assertSelectorTextNotContains('main', 'mine@example.org');
        self::assertTrue($this->emailOf($player)?->isOn);

        $this->client->submitForm('Turn off e-mails');

        self::assertResponseRedirects($this->linkFor($player));
        $stored = $this->emailOf($player);
        self::assertFalse($stored?->isOn);
        self::assertSame('mine@example.org', $stored->address);
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'E-mails are off');
        self::assertSelectorNotExists('main form');
    }

    /** RFC 8058: a mail server sends this, without cookies, and follows no redirect. */
    public function testTheButtonOfAMailProgramTurnsItOff(): void
    {
        $player = $this->playerWithEmail();

        $this->client->request('POST', $this->linkFor($player), ['List-Unsubscribe' => 'One-Click'], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(200);
        self::assertFalse($this->emailOf($player)?->isOn);
    }

    public function testNobodyCanMakeSuchALink(): void
    {
        $player = $this->playerWithEmail();
        $other = $this->playerWithEmail();

        $forged = str_replace('/' . $other->id . '?', '/' . $player->id . '?', $this->linkFor($other));
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $forged);
            self::assertResponseStatusCodeSame(410, $method);
            self::assertSelectorTextSame('h1', 'This link does not work');
        }
        self::assertTrue($this->emailOf($player)?->isOn);
    }

    public function testTheLinkStillAnswersWhenTheAddressIsGone(): void
    {
        $this->client->request('GET', $this->linkFor($this->persistUser()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'E-mails are off');
    }

    private function linkFor(UserEntity $player): string
    {
        return substr(static::getContainer()->get(EmailNotificationLinks::class)->turnOff($player), \strlen('http://localhost'));
    }

    private function playerWithEmail(): UserEntity
    {
        $player = $this->persistUser();
        $email = new UserEmailEntity($player);
        $email->address = 'mine@example.org';
        $email->onSince = new DateTimeImmutable('-1 day');
        $this->entityManager->persist($email);
        $this->entityManager->flush();

        return $player;
    }
}
