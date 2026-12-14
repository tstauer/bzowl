<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Message\DeleteUnconfirmedEmailMessage;
use App\MessageHandler\DeleteUnconfirmedEmailMessageHandler;
use DateTimeImmutable;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page behind the confirmation link. Only the player confirms, signed in:
 * after a typing mistake a stranger has the link (the user, 2026-12-13).
 */
final class EmailConfirmPageTest extends EmailNotificationsTestCase
{
    use ClockSensitiveTrait;

    /** Mail programs open links on their own. */
    public function testOpeningTheLinkChangesNothingTheButtonTurnsItOn(): void
    {
        $player = $this->persistUser();
        $link = $this->linkFor($player, 'newbie@example.org');

        $this->client->request('GET', $link);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Confirm e-mail address');
        self::assertSelectorTextContains('main', 'newbie@example.org');
        self::assertFalse($this->emailOf($player)?->isOn);

        $this->client->submitForm('Confirm and turn on e-mails');

        self::assertResponseRedirects(self::PAGE);
        $stored = $this->emailOf($player);
        self::assertTrue($stored?->isOn);
        self::assertSame('newbie@example.org', $stored->address);
        self::assertNull($stored->pendingAddress);
        self::assertNull($stored->pendingSince);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.alert--success .alert__title', 'E-mails are on');
        // Said once: not again on the next visit.
        $this->client->request('GET', self::PAGE);
        self::assertSelectorNotExists('.alert--success');
    }

    public function testSignedOutThePageAsksForTheLoginAndComesBackAfterIt(): void
    {
        $player = $this->persistUser();
        $link = $this->linkFor($player, 'newbie@example.org');
        $this->client->getCookieJar()->clear();

        $crawler = $this->client->request('GET', $link);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Log in as ' . $player->username . ' to confirm.');
        self::assertSelectorTextContains('main', 'Not you? Close this page.');
        // Whoever has the link knows the address; nobody else needs to read it here.
        self::assertSelectorTextNotContains('main', 'newbie@example.org');
        self::assertSame(['/login/bzbb'], $crawler->filter('main a.btn')->each(static fn(Crawler $a): string => (string) $a->attr('href')));
        self::assertCount(0, $crawler->filter('main form'));

        $this->client->click($crawler->filter('main a.btn')->link());
        $this->logInAs($player);

        self::assertResponseRedirects('http://localhost' . $link);
        $this->client->followRedirect();
        $this->client->submitForm('Confirm and turn on e-mails');
        self::assertTrue($this->emailOf($player)?->isOn);

        // Only this once: the next login leads home again.
        $this->logInAs($player);
        self::assertResponseRedirects('/');
    }

    public function testAnotherPlayerCannotConfirm(): void
    {
        $player = $this->persistUser();
        $link = $this->linkFor($player, 'stranger@example.org');
        $this->logInAs($this->persistUser('other'));

        $crawler = $this->client->request('GET', $link);

        self::assertSelectorTextContains('main', 'This link is for ' . $player->username . '.');
        self::assertCount(0, $crawler->filter('main form'));

        $this->client->request('POST', $link, ['_token' => 'csrf-token'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->emailOf($player)?->isOn);
    }

    public function testOnlyTheNewestLinkWorksAndOnlyOnce(): void
    {
        self::mockTime('2026-12-13 12:00:00');
        $player = $this->persistUser();
        $old = $this->linkFor($player, 'newbie@example.org');
        self::mockTime('2026-12-13 12:06:00');
        static::getContainer()->get('limiter.confirmation_link_gap')->create((string) $player->id)->reset();
        $this->client->request('GET', self::PAGE);
        $this->client->submitForm('Send the link again');
        $new = $this->linkIn((string) $this->sentEmail()->getTextBody());

        $this->client->request('GET', $old);
        $this->assertNoLongerWorks();

        $this->client->request('GET', $new);
        $this->client->submitForm('Confirm and turn on e-mails');
        $this->client->request('GET', $new);
        $this->assertNoLongerWorks();
    }

    public function testALinkEndsAfterSevenDaysAndCannotBeChanged(): void
    {
        self::mockTime('2026-12-13 12:00:00');
        $player = $this->persistUser();
        $link = $this->linkFor($player, 'newbie@example.org');

        $this->client->request('GET', str_replace('since=', 'since=1', $link));
        $this->assertNoLongerWorks();

        self::mockTime('2026-12-20 12:00:01');
        $this->client->request('GET', $link);
        $this->assertNoLongerWorks();
    }

    public function testAnAddressNobodyConfirmsIsDeletedAfterSevenDays(): void
    {
        self::mockTime('2026-12-13 12:00:00');
        $player = $this->persistUser();
        $this->linkFor($player, 'newbie@example.org');
        $sent = static::getContainer()->get('messenger.transport.async')->get();
        // It waits, so the transport does not hand it out yet.
        self::assertSame([], iterator_to_array($sent));

        $handler = static::getContainer()->get(DeleteUnconfirmedEmailMessageHandler::class);
        $handler(new DeleteUnconfirmedEmailMessage((int) $player->id, new DateTimeImmutable('2026-12-13 11:00:00')->getTimestamp()));
        self::assertNotNull($this->emailOf($player), 'a newer link was sent since');

        $handler(new DeleteUnconfirmedEmailMessage((int) $player->id, new DateTimeImmutable('2026-12-13 12:00:00')->getTimestamp()));
        self::assertNull($this->emailOf($player));
    }

    private function assertNoLongerWorks(): void
    {
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextSame('h1', 'This link no longer works');
    }

    private function linkFor(UserEntity $player, string $address): string
    {
        $this->logInAs($player);
        $this->askForLink($address);

        return $this->linkIn((string) $this->sentEmail()->getTextBody());
    }

    private function linkIn(string $text): string
    {
        self::assertSame(1, preg_match('~http://localhost(/email-notifications/confirm/\S+)~', $text, $match));

        return $match[1];
    }
}
