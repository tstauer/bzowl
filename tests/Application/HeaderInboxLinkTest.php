<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Enum\PermissionEnum;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The envelope in the header: the page carries it without a number, the same
 * for every signed-in player, and the browser asks for the unread count and
 * remembers it (design/daylight/README.md "Header unread count: remembered
 * between pages"). Every count names its player and its time, so the browser
 * never shows it to somebody else nor prefers an older one. What the browser
 * does with it: tests/e2e/unread_count.spec.ts.
 */
final class HeaderInboxLinkTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testThePageCarriesTheEnvelopeWithoutANumber(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(2);

        $crawler = $this->client->request('GET', '/news');
        self::assertResponseIsSuccessful();

        $link = $crawler->filter('header a.site-header__inbox[data-controller="inbox-count"]');
        self::assertCount(1, $link);
        self::assertSame('/messages/unread', $link->attr('data-inbox-count-url-value'));
        self::assertNull($link->attr('data-inbox-count-known-value'));
        self::assertSame('/messages', $link->attr('href'));
        self::assertSame('Messages', $link->attr('aria-label'));
        $count = $link->filter('.site-header__count');
        self::assertSame('', $count->text());
        self::assertNotNull($count->attr('hidden'));
        self::assertSame('true', $count->attr('aria-hidden'));
        // The envelope is the one way to the messages (the user, 2026-12-12).
        self::assertCount(0, $crawler->filter('#main-navigation-menu a[href^="/messages"]'));
    }

    #[TestWith([0])]
    #[TestWith([2])]
    #[TestWith([120])]
    public function testTheAnswerSaysWhoseCountItIsAndWhenItWasCounted(int $unread): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread($unread);

        $before = $this->now();
        $this->client->request('GET', '/messages/unread');
        self::assertResponseIsSuccessful();

        $this->assertCounted($unread, $before, (string) $this->client->getResponse()->getContent());
    }

    public function testNoCacheKeepsTheAnswer(): void
    {
        $this->logInAsFixturePersona('player1');
        $this->client->request('GET', '/messages/unread');

        self::assertResponseIsSuccessful();
        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringContainsString('private', $cacheControl);
    }

    /** Not the way to the forum: the browser could not tell it from a lost connection. */
    public function testWithoutASessionTheAnswerSaysSo(): void
    {
        $this->client->request('GET', '/messages/unread');

        self::assertResponseStatusCodeSame(401);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testWhoMayNotReadMessagesGetsNoCount(): void
    {
        $player = $this->fixtureUser('player1');
        $player->setPermissions(array_values(array_diff($player->getPermissions(), [PermissionEnum::MESSAGE_VIEW->value])));
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');
        $this->client->request('GET', '/messages/unread');

        self::assertResponseStatusCodeSame(403);
    }

    #[TestWith(['/messages'])]
    #[TestWith(['/messages/folder/inbox'])]
    #[TestWith(['/messages/folder/outbox'])]
    public function testAListOfMessagesCarriesTheCount(string $list): void
    {
        $this->logInAsFixturePersona('player1');
        $this->unread(2);

        $before = $this->now();
        $this->assertCounted(2, $before, $this->knownCount($this->client->request('GET', $list)));
    }

    public function testAMessageCarriesTheCountAfterItWasRead(): void
    {
        $this->logInAsFixturePersona('player1');
        $opened = $this->unread(2);

        $before = $this->now();
        $this->assertCounted(1, $before, $this->knownCount($this->client->request('GET', sprintf('/messages/%d/show', $opened?->id))));
    }

    public function testDeletingAnUnreadMessageLeadsToAListWithTheNewCount(): void
    {
        $this->logInAsFixturePersona('player1');
        $deleted = $this->unread(2);

        $this->client->request('GET', sprintf('/messages/%d/delete', $deleted?->id));
        $before = $this->now();
        $this->client->submit($this->client->getCrawler()->filter('main form')->form());
        self::assertResponseRedirects('/messages/folder/inbox');

        $this->assertCounted(1, $before, $this->knownCount($this->client->followRedirect()));
    }

    private function knownCount(Crawler $page): string
    {
        self::assertResponseIsSuccessful();

        return (string) $page->filter('header a.site-header__inbox')->attr('data-inbox-count-known-value');
    }

    private function assertCounted(int $count, int $notBefore, string $json): void
    {
        self::assertJson($json);
        $answer = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['viewerId', 'count', 'countedAt'], array_keys($answer));
        self::assertSame($this->fixtureUser('player1')->id, $answer['viewerId']);
        self::assertSame($count, $answer['count']);
        self::assertGreaterThanOrEqual($notBefore, $answer['countedAt']);
        self::assertLessThanOrEqual($this->now(), $answer['countedAt']);
    }

    /** Milliseconds, as the browser counts. */
    private function now(): int
    {
        return (int) new DateTimeImmutable()->format('Uv');
    }

    /**
     * Marks every inbox copy of player1 read, then adds the given number of
     * unread ones and returns the last; the transaction rolls it all back.
     */
    private function unread(int $count): ?MessageEntity
    {
        $message = null;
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

        return $message;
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
