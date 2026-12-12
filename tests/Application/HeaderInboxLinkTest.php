<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The envelope in the header: the page carries it without a number, the same
 * for every signed-in player, and the browser loads the unread count from its
 * own address (design/daylight/README.md "Messages: nothing unread", "Big
 * numbers", "Header unread count"). That answer is the viewer's own, so no
 * cache may keep it.
 */
final class HeaderInboxLinkTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testThePageCarriesTheEnvelopeWithoutANumberInAFrameThatLoadsTheCount(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(2);

        $crawler = $this->client->request('GET', '/messages/folder/outbox');
        self::assertResponseIsSuccessful();

        $frame = $crawler->filter('header turbo-frame#header-inbox');
        self::assertCount(1, $frame);
        self::assertSame('/messages/inbox-link', $frame->attr('src'));
        self::assertSame('_top', $frame->attr('target'));
        $link = $frame->filter('a.site-header__inbox');
        self::assertSame('/messages', $link->attr('href'));
        self::assertSame('Messages', $link->attr('aria-label'));
        self::assertCount(0, $link->filter('.site-header__count'));
        // The envelope is the one way to the messages (the user, 2026-12-12).
        self::assertCount(0, $crawler->filter('#main-navigation-menu a[href^="/messages"]'));
    }

    public function testNothingUnreadShowsNoNumber(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(0);

        $link = $this->inboxLink();
        self::assertSame('Messages', $link->attr('aria-label'));
        self::assertCount(0, $link->filter('.site-header__count'));
    }

    public function testUnreadMessagesShowTheirNumber(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(2);

        $link = $this->inboxLink();
        self::assertSame('Messages, 2 unread', $link->attr('aria-label'));
        $count = $link->filter('.site-header__count');
        self::assertSame('2', $count->text());
        self::assertSame('true', $count->attr('aria-hidden'));
    }

    public function testFromAHundredTheNumberSays99PlusAndTheNameKeepsTheCount(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(120);

        $link = $this->inboxLink();
        self::assertSame('Messages, 120 unread', $link->attr('aria-label'));
        self::assertSame('99+', $link->filter('.site-header__count')->text());
    }

    public function testNinetyNineStaysANumber(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(99);

        self::assertSame('99', $this->inboxLink()->filter('.site-header__count')->text());
    }

    public function testNoCacheKeepsTheAnswer(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->client->request('GET', '/messages/inbox-link');

        self::assertResponseIsSuccessful();
        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringContainsString('private', $cacheControl);
    }

    public function testWithoutASessionThereIsNoFrame(): void
    {
        $this->client->request('GET', '/messages/inbox-link');

        // The login page: no frame, so the browser shows "?" (Turbo's frame-missing).
        self::assertResponseRedirects();
        self::assertStringNotContainsString('header-inbox', (string) $this->client->getResponse()->getContent());
    }

    private function inboxLink(): Crawler
    {
        $crawler = $this->client->request('GET', '/messages/inbox-link');
        self::assertResponseIsSuccessful();
        $link = $crawler->filter('turbo-frame#header-inbox a.site-header__inbox');
        self::assertCount(1, $link);

        return $link;
    }

    /**
     * Marks every inbox copy of player1 read, then adds the given number of
     * unread ones; the transaction rolls it all back.
     */
    private function unread(int $count): void
    {
        $player = $this->fixtureUser('player1');
        $sender = $this->fixtureUser('player2');

        $this->entityManager->createQueryBuilder()
            ->update(MessageRecipientEntity::class, 'mr')
            ->set('mr.status', ':read')
            ->where('mr.user = :user')
            ->setParameter('read', MessageStatusEnum::READ)
            ->setParameter('user', $player)
            ->getQuery()
            ->execute();

        for ($i = 0; $i < $count; ++$i) {
            $message = new MessageEntity();
            $message->sender = $sender;
            $message->subject = 'Header count test ' . $i;
            $message->content = 'Body.';
            $message->addressedUsers->add($player);

            $copy = new MessageRecipientEntity();
            $copy->user = $player;
            $copy->folder = MessageFolderEnum::INBOX;
            $copy->status = MessageStatusEnum::UNREAD;
            $message->addRecipient($copy);
            $this->entityManager->persist($message);
        }
        $this->entityManager->flush();
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }

    private function fixtureUser(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s".', $username));

        return $user;
    }
}
