<?php

declare(strict_types=1);

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** After the login a player is back where they wanted to be, on every page (the user, 2026-12-14). */
final class LoginReturnPageTest extends WebTestCase
{
    private const string FORUM_LOGIN = 'https://my.bzflag.org/weblogin.php';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** Such as the link in an e-mail about an unread message. */
    #[TestWith(['/messages'])]
    #[TestWith(['/messages?page=2'])]
    #[TestWith(['/messages/create'])]
    public function testAPageThatNeedsALoginComesBackAfterIt(string $page): void
    {
        $this->client->request('GET', $page);
        self::assertStringStartsWith(self::FORUM_LOGIN, (string) $this->client->getResponse()->headers->get('Location'));

        $this->logIn();

        self::assertResponseRedirects('http://localhost' . $page);
    }

    public function testLogInLeadsBackToThePageItWasPressedOn(): void
    {
        $crawler = $this->client->request('GET', '/teams?sort=name');
        $this->client->click($crawler->filter('.site-header__login')->link());
        self::assertStringStartsWith(self::FORUM_LOGIN, (string) $this->client->getResponse()->headers->get('Location'));

        $this->logIn();

        self::assertResponseRedirects('http://localhost/teams?sort=name');
    }

    public function testThePageTheyWantedCountsNotTheOneWithTheLinkToIt(): void
    {
        $this->client->request('GET', '/messages', server: ['HTTP_REFERER' => 'http://localhost/news']);

        $this->logIn();

        self::assertResponseRedirects('http://localhost/messages');
    }

    public function testOnlyTheLoginThatFollowsLeadsThere(): void
    {
        $this->client->request('GET', '/messages');
        $this->logIn();

        $this->logIn();

        self::assertResponseRedirects('/');
    }

    /** A tab left open keeps loading its parts after the session ended. */
    public function testAPartOfAPageIsNoPlaceToComeBackTo(): void
    {
        $this->client->request('GET', '/messages/create');
        $this->client->request('GET', '/messages', server: ['HTTP_TURBO_FRAME' => 'home-your-team']);

        $this->logIn();

        self::assertResponseRedirects('http://localhost/messages/create');
    }

    /** No link from outside chooses where a login leads. */
    #[TestWith(['https://example.org/teams'])]
    #[TestWith(['http://localhost.example.org/teams'])]
    #[TestWith(['http://localhost@example.org/teams'])]
    #[TestWith(['not an address'])]
    #[TestWith([''])]
    public function testAnotherWebsiteIsNoPlaceToComeBackTo(string $referrer): void
    {
        $this->client->request('GET', '/login/bzbb', server: ['HTTP_REFERER' => $referrer]);

        $this->logIn();

        self::assertResponseRedirects('/');
    }

    /** "//example.org" alone would be another website. */
    public function testAPathThatLooksLikeAWebsiteStaysHere(): void
    {
        $this->client->request('GET', '/login/bzbb', server: ['HTTP_REFERER' => 'http://localhost//example.org/teams']);

        $this->logIn();

        self::assertResponseRedirects('http://localhost//example.org/teams');
    }

    private function logIn(): void
    {
        // Typed into the address bar: no page before it.
        $this->client->getHistory()->clear();
        $this->client->request('GET', '/login/test/player1');
    }
}
