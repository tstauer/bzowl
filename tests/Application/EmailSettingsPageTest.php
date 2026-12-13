<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\MessageKindEnum;
use App\Enum\UserStatusEnum;
use App\Service\UserService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

/** The page of a player whose address is confirmed. */
final class EmailSettingsPageTest extends EmailNotificationsTestCase
{
    private const string ON_SINCE = '2026-12-01 10:00:00';

    public function testThePageSaysThatItIsOnAndWhereTheEmailsGo(): void
    {
        $this->logInAs($this->playerWithEmail(kinds: [MessageKindEnum::TEAM]));

        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSelectorTextContains('.form-section__state', 'On. E-mails go to mine@example.org.');
        self::assertSame(['team'], $crawler->filter('input[type="checkbox"][checked]')->each(static fn(Crawler $box): string => (string) $box->attr('value')));
        self::assertSame(['Save', 'Turn off e-mails'], $this->buttons($crawler));
        self::assertSelectorTextContains('main', 'Your address stays stored until you remove it.');
    }

    public function testSavingChangesTheKindsOnly(): void
    {
        $player = $this->playerWithEmail();
        $this->logInAs($player);

        $this->saveKinds('Save', ['personal']);

        self::assertResponseRedirects(self::PAGE);
        $stored = $this->emailOf($player);
        self::assertSame([MessageKindEnum::PERSONAL], $stored?->kinds);
        self::assertEquals(new DateTimeImmutable(self::ON_SINCE), $stored->onSince);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.alert--success .alert__title', 'Saved');
    }

    public function testWithoutAnyKindNothingIsSaved(): void
    {
        $player = $this->playerWithEmail();
        $this->logInAs($player);

        $this->saveKinds('Save', []);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#email_kinds_errors', 'E-mail me about: Tick at least one');
        self::assertCount(3, $this->emailOf($player)?->kinds ?? []);
    }

    public function testTurningOffKeepsTheAddressAndTheKinds(): void
    {
        $player = $this->playerWithEmail(kinds: [MessageKindEnum::PERSONAL, MessageKindEnum::AUTOMATIC]);
        $this->logInAs($player);
        $this->client->request('GET', self::PAGE);

        $this->client->submitForm('Turn off e-mails');

        self::assertResponseRedirects(self::PAGE);
        $stored = $this->emailOf($player);
        self::assertFalse($stored?->isOn);
        self::assertSame('mine@example.org', $stored->address);

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.form-section__state', 'Off. Your address mine@example.org stays stored until you remove it.');
        self::assertSame(['Turn on e-mails', 'Remove address'], $this->buttons($crawler));
        self::assertCount(2, $crawler->filter('input[type="checkbox"][checked]'));
    }

    /** What arrived while it was off is never e-mailed, so "since" is now. */
    public function testTurningOnAgainNeedsNoNewLink(): void
    {
        $player = $this->playerWithEmail(on: false);
        $this->logInAs($player);

        $this->saveKinds('Turn on e-mails', ['team']);

        self::assertResponseRedirects(self::PAGE);
        self::assertEmailCount(0);
        $stored = $this->emailOf($player);
        self::assertTrue($stored?->isOn);
        self::assertGreaterThan(new DateTimeImmutable('-1 minute'), $stored->onSince);
        self::assertSame([MessageKindEnum::TEAM], $stored->kinds);
    }

    /** A page left open in another tab: "Save" there must not turn e-mails on again. */
    public function testSavingWhileItIsOffTurnsNothingOn(): void
    {
        $player = $this->playerWithEmail();
        $this->logInAs($player);
        $form = $this->client->request('GET', self::PAGE)->selectButton('Save')->form();
        $this->client->submitForm('Turn off e-mails');

        $this->client->submit($form);

        self::assertFalse($this->emailOf($player)?->isOn);
    }

    public function testRemovingTheAddressLeavesNothing(): void
    {
        $player = $this->playerWithEmail(on: false);
        $this->logInAs($player);
        $this->client->request('GET', self::PAGE);

        $this->client->submitForm('Remove address');

        self::assertResponseRedirects(self::PAGE);
        self::assertNull($this->emailOf($player));
        $this->client->followRedirect();
        self::assertSelectorTextSame('.alert--success .alert__title', 'Address removed');
        self::assertSelectorExists('#email_start_address');
    }

    public function testAnAddressNotConfirmedYetCanBeChangedOrRemoved(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player);
        $this->askForLink('typo@example.org');

        $crawler = $this->client->followRedirect();

        self::assertSame(['Send the link again', 'Remove address'], $this->buttons($crawler));
        self::assertSame(self::PAGE . '/address', $crawler->selectLink('Change address')->attr('href'));
        $this->client->submitForm('Remove address');
        self::assertNull($this->emailOf($player));
    }

    /** The limits count for the new address as well. */
    public function testRemovingAndEnteringAgainDoesNotResetTheLimits(): void
    {
        $this->logInAs($this->persistUser());
        $this->askForLink('victim@example.org');
        $this->client->followRedirect();
        $this->client->submitForm('Remove address');

        $this->askForLink('victim@example.org');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testTheOldAddressStaysUntilTheNewOneIsConfirmed(): void
    {
        $player = $this->playerWithEmail();
        $this->logInAs($player);
        $this->client->request('GET', self::PAGE);

        $this->client->clickLink('Change address');
        self::assertSelectorTextSame('h1', 'Change e-mail address');
        self::assertSelectorTextContains('.page-lede', 'E-mails go to mine@example.org until you have confirmed the new address.');
        $this->client->submitForm('Send confirmation link', ['email_change[address]' => 'new@example.org']);

        self::assertResponseRedirects(self::PAGE);
        $email = $this->sentEmail();
        self::assertSame('new@example.org', $email->getTo()[0]->getAddress());
        self::assertSame(1, preg_match('~http://localhost(/\S+)~', (string) $email->getTextBody(), $link));
        $stored = $this->emailOf($player);
        self::assertSame('mine@example.org', $stored?->address);
        self::assertTrue($stored->isOn);

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('.alert--info .alert__title', 'Confirm your new address');
        self::assertSelectorTextContains('.alert--info', 'Until then, e-mails go to the old address.');
        self::assertSame(['Send the link again', 'Keep the old address', 'Save', 'Turn off e-mails'], $this->buttons($crawler));

        $this->client->request('GET', $link[1]);
        $this->client->submitForm('Confirm address');

        $stored = $this->emailOf($player);
        self::assertSame('new@example.org', $stored?->address);
        // The same start: messages e-mailed before the change stay known.
        self::assertEquals(new DateTimeImmutable(self::ON_SINCE), $stored->onSince);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.alert--success .alert__title', 'Address changed');
    }

    public function testTheOldAddressCanBeKept(): void
    {
        $player = $this->playerWithEmail();
        $this->logInAs($player);
        $this->client->request('GET', self::PAGE . '/address');
        $this->client->submitForm('Send confirmation link', ['email_change[address]' => 'new@example.org']);
        $this->client->followRedirect();

        $this->client->submitForm('Keep the old address');

        $stored = $this->emailOf($player);
        self::assertNull($stored?->pendingAddress);
        self::assertSame('mine@example.org', $stored?->address);
        self::assertTrue($stored->isOn);
    }

    public function testAWrongNewAddressSaysSoAtTheField(): void
    {
        $this->logInAs($this->playerWithEmail());
        $this->client->request('GET', self::PAGE . '/address');

        $this->client->submitForm('Send confirmation link', ['email_change[address]' => 'new@example']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#email_change_errors', 'New e-mail address: Enter a full e-mail address');
        self::assertEmailCount(0);
    }

    /** Who cannot log in cannot turn it off, and has no use for it (the user, 2026-12-13). */
    #[TestWith([UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith([UserStatusEnum::DELETED])]
    public function testTheAddressGoesWhenTheAccountIsDisabledOrDeleted(UserStatusEnum $status): void
    {
        $player = $this->playerWithEmail();
        $admin = $this->persistUser('admin');
        $users = static::getContainer()->get(UserService::class);

        if ($status === UserStatusEnum::DELETED) {
            $users->deleteUser($admin, $player);
        } else {
            $player->status = $status;
            $users->updateUser($admin, $player);
        }

        self::assertNull($this->emailOf($player));
    }

    public function testAnotherSiteCannotPressTheButtons(): void
    {
        $player = $this->playerWithEmail();
        $this->logInAs($player);

        foreach (['link', 'off', 'remove', 'keep'] as $action) {
            $this->client->request('POST', self::PAGE . '/' . $action, server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
            self::assertResponseStatusCodeSame(403, $action);
        }
        self::assertTrue($this->emailOf($player)?->isOn);
    }

    /** @param list<MessageKindEnum>|null $kinds */
    private function playerWithEmail(bool $on = true, ?array $kinds = null): UserEntity
    {
        $player = $this->persistUser();
        $email = new UserEmailEntity($player);
        $email->address = 'mine@example.org';
        $email->onSince = $on ? new DateTimeImmutable(self::ON_SINCE) : null;
        $email->kinds = $kinds ?? $email->kinds;
        $this->entityManager->persist($email);
        $this->entityManager->flush();

        return $player;
    }

    /** @param list<string> $kinds */
    private function saveKinds(string $button, array $kinds): void
    {
        $form = $this->client->request('GET', self::PAGE)->selectButton($button)->form();
        $this->client->request('POST', $form->getUri(), ['email_kinds' => ['kinds' => $kinds, '_token' => $form['email_kinds[_token]']->getValue()]]);
    }

    /** @return list<string> */
    private function buttons(Crawler $page): array
    {
        return $page->filter('main button .btn__label')->each(static fn(Crawler $label): string => $label->text());
    }
}
