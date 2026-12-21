<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Profile form pages (edit / delete): cancel returns to the profile the flow
 * was entered from, not to the player list. The UserVoter confines editing
 * and deleting to the account itself (or admins), so the referee persona —
 * which holds USER_EDIT and USER_DELETE — exercises the flow on its own
 * profile.
 */
final class UserFormPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testOwnProfileHasBreadcrumbAndEditAsPrimaryAction(): void
    {
        $referee = $this->fixturePersona('referee1');

        $this->logInAsFixturePersona('referee1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $referee->id));

        self::assertResponseIsSuccessful();
        self::assertSame('/users', $crawler->filter('nav.breadcrumb a')->attr('href'));
        self::assertSame('referee1', $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
        $primary = $crawler->filter('.card__header.has-page-actions .page-actions .btn--primary');
        self::assertCount(1, $primary, 'one primary action per page');
        self::assertSame(sprintf('/users/%d/edit', $referee->id), $primary->attr('href'));
    }

    public function testCancelOnProfileEditReturnsToProfile(): void
    {
        $referee = $this->fixturePersona('referee1');

        $this->logInAsFixturePersona('referee1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $referee->id));

        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/users/%d/show', $referee->id), $cancelLink->attr('href'));
    }

    public function testCancelOnProfileDeleteReturnsToProfile(): void
    {
        $referee = $this->fixturePersona('referee1');

        $this->logInAsFixturePersona('referee1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/delete', $referee->id));

        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/users/%d/show', $referee->id), $cancelLink->attr('href'));
    }

    public function testARefusedNameStaysInItsFieldAndTheBreadcrumbKeepsThePlayers(): void
    {
        $this->logInAsFixturePersona('admin1');
        $player = $this->fixturePersona('referee1');
        $form = $this->client->request('GET', '/users/' . $player->id . '/edit')->filter('form[name="user_edit"]')->form();
        $form['user_edit[username]'] = 'renamed-player';

        // Refused as a whole: it does not come from this website.
        $crawler = $this->client->submit($form, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('referee1', trim($crawler->filter('nav.breadcrumb li')->eq(1)->text()));
    }

    private function fixturePersona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
