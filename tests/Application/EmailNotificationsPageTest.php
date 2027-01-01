<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Enum\MessageKindEnum;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

/** Entering an address sends a link to it and turns nothing on yet. */
final class EmailNotificationsPageTest extends EmailNotificationsTestCase
{
    public function testTheAccountMenuLeadsThere(): void
    {
        $this->logInAs($this->persistUser());

        $crawler = $this->client->request('GET', '/news');

        self::assertSame(
            ['My profile', 'Team invitations', 'E-mail notifications', 'Log out'],
            $crawler->filter('#account-menu li a')->each(static fn(Crawler $link): string => trim($link->text())),
        );
        self::assertSame(self::PAGE, $crawler->selectLink('E-mail notifications')->attr('href'));
    }

    public function testThePageIsForPlayersOnly(): void
    {
        $this->client->request('GET', self::PAGE);

        self::assertStringStartsWith('https://my.bzflag.org/weblogin.php', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAPlayerWithoutAnAddressReadsThatItIsOff(): void
    {
        $this->logInAs($this->persistUser());

        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'E-mail notifications');
        self::assertSelectorTextContains('form', 'Off. Enter your address');
        $address = $crawler->filter('#email_start_address');
        self::assertSame('email', $address->attr('type'));
        self::assertSame('email', $address->attr('autocomplete'));
        self::assertSame('', (string) $address->attr('value'));
        self::assertSame(
            ['Messages to you', 'Messages to your team', 'Automatic messages'],
            $crawler->filter('fieldset .form-option__title')->each(static fn(Crawler $label): string => $label->text()),
        );
        self::assertCount(3, $crawler->filter('fieldset input[checked]'));
        // The viewer's own, so no cache may keep it.
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testEnteringAnAddressSendsOneLinkAndTurnsNothingOn(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);

        $this->askForLink('newbie@example.org', ['personal', 'automatic']);

        self::assertResponseRedirects(self::PAGE);
        $email = $this->sentEmail();
        self::assertSame('newbie@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('Confirm your e-mail address for BZOWL', $email->getSubject());
        self::assertSame('BZOWL', $email->getFrom()[0]->getName());
        self::assertSame('auto-generated', $email->getHeaders()->get('Auto-Submitted')?->getBodyAsString());
        foreach ([(string) $email->getTextBody(), (string) $email->getHtmlBody()] as $body) {
            self::assertStringContainsString((string) $player->username, $body);
            self::assertMatchesRegularExpression('~http://localhost/email-notifications/confirm/' . $player->id . '\?~', $body);
            self::assertStringContainsString('Not you? Ignore this e-mail.', $body);
        }

        $stored = $this->emailOf($player);
        self::assertNotNull($stored);
        self::assertNull($stored->address);
        self::assertFalse($stored->isOn);
        self::assertSame('newbie@example.org', $stored->pendingAddress);
        self::assertSame([MessageKindEnum::PERSONAL, MessageKindEnum::AUTOMATIC], $stored->kinds);

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('.alert--info .alert__title', 'Not on yet: confirm your address');
        self::assertSelectorTextContains('.alert--info', 'newbie@example.org');
        self::assertCount(0, $crawler->filter('input[type="email"]'));
    }

    public function testAnIncompleteFormNamesBothProblemsAndSendsNothing(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);

        $crawler = $this->askForLink('newbie@example', []);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertNull($this->emailOf($player));
        self::assertSelectorTextSame('#email_start_errors .alert__title', '2 problems need your attention');
        self::assertSame([
            'E-mail address: Enter a full e-mail address, like name@example.org.',
            'E-mail me about: Tick at least one, or you would get no e-mails.',
        ], $crawler->filter('#email_start_errors a')->each(static fn(Crawler $link): string => $link->text()));
    }

    /** The browser lets these through, no mail server does; the error would carry the address into the log. */
    #[TestWith(['max.@example.org'])]
    #[TestWith(['a..b@example.org'])]
    #[TestWith(['.a@example.org'])]
    public function testAnAddressNoMailServerTakesIsRefusedInTheForm(string $address): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);

        $this->askForLink($address);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#email_start_errors', 'Enter a full e-mail address, like name@example.org.');
        self::assertEmailCount(0);
        self::assertNull($this->emailOf($player));
    }

    public function testWhenTheMailServerRefusesNothingIsStored(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willThrowException(new TransportException('550 <newbie@example.org> unknown'));
        static::getContainer()->set('mailer.transports', $transport);
        $player = $this->persistUser();
        $this->logInAs($player);

        $this->askForLink('newbie@example.org');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#email_start_errors', 'The link could not be sent.');
        self::assertNull($this->emailOf($player));
    }

    public function testTheLinkCanBeSentAgain(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);
        $this->askForLink('newbie@example.org');
        $this->endTheGap($player);

        $this->client->followRedirect();
        $this->client->submitForm('Send the link again');

        self::assertResponseRedirects(self::PAGE);
        self::assertSame('newbie@example.org', $this->sentEmail()->getTo()[0]->getAddress());
    }

    /** "Check the address" needs the address: the page shows it nowhere else. */
    public function testALinkThatCouldNotGoOutAgainNamesItsAddress(): void
    {
        $sent = 0;
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(static function () use (&$sent): null {
            return ++$sent === 1 ? null : throw new TransportException('550 <newbie@example.org> unknown');
        });
        static::getContainer()->set('mailer.transports', $transport);
        $player = $this->persistUser();
        $this->logInAs($player);
        $this->askForLink('newbie@example.org');
        $this->endTheGap($player);
        $this->client->followRedirect();

        $this->client->submitForm('Send the link again');

        self::assertResponseStatusCodeSame(502);
        self::assertSelectorTextSame('.alert--warning .alert__title', 'Not on yet: no new link sent');
        self::assertSelectorTextContains('.alert--warning', 'The link to newbie@example.org could not be sent. Check the address, or try again later.');
    }

    /** The user, 2026-12-13: nobody may flood a mailbox with links. */
    public function testASecondLinkWithinFiveMinutesIsNotSent(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);
        $this->askForLink('newbie@example.org');

        $this->client->followRedirect();
        $this->client->submitForm('Send the link again');

        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
        self::assertSelectorTextSame('.alert--warning .alert__title', 'Not on yet: no new link sent');
        self::assertSelectorTextContains('.alert--warning', 'At most 3 links a day, 5 minutes apart.');
        self::assertSelectorExists('.alert--warning time');
    }

    public function testTheFourthLinkOfTheDayIsNotSent(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);
        $this->askForLink('newbie@example.org');
        for ($link = 2; $link <= 3; ++$link) {
            $this->endTheGap($player);
            $this->client->request('GET', self::PAGE);
            $this->client->submitForm('Send the link again');
            self::assertEmailCount(1);
        }

        $this->endTheGap($player);
        $this->client->request('GET', self::PAGE);
        $this->client->submitForm('Send the link again');

        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
    }

    /** Several accounts cannot share the work, nor does another spelling help. */
    public function testOneAddressGetsThreeLinksADayFromAllPlayersTogether(): void
    {
        foreach (['victim@example.org', 'VICTIM@example.org', ' victim@Example.org '] as $address) {
            $this->logInAs($this->persistUser());
            $this->askForLink($address);
            self::assertEmailCount(1);
        }

        $fourth = $this->persistUser();
        $this->logInAs($fourth);
        $this->askForLink('victim@example.org');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertNull($this->emailOf($fourth));
        self::assertSelectorTextContains('#email_start_errors', 'No link sent: at most 3 a day go to one address, and 3 from one player, 5 minutes apart.');
    }

    /** A refused address costs the player none of their own three links. */
    public function testARefusedAddressDoesNotUseUpTheLinksOfThePlayer(): void
    {
        for ($link = 1; $link <= 3; ++$link) {
            $this->logInAs($this->persistUser());
            $this->askForLink('victim@example.org');
        }
        $this->logInAs($this->persistUser());
        $this->askForLink('victim@example.org');
        self::assertEmailCount(0);

        $this->askForLink('mine@example.org');

        self::assertEmailCount(1);
    }

    private function endTheGap(UserEntity $player): void
    {
        static::getContainer()->get('limiter.confirmation_link_gap')->create((string) $player->id)->reset();
    }
}
