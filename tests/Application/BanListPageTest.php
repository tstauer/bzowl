<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Controller\BanController;
use App\Entity\NewsEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * /bans: who is banned from league matches, and why. Like the news: newest
 * first, then the announcements of the old website's page "Bans".
 */
final class BanListPageTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-09-27 18:00:00 UTC';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        // The list is the same for everyone, so these tests start from none.
        $this->entityManager->createQuery('DELETE FROM ' . UserBanEntity::class)->execute();
        $this->entityManager->createQuery('DELETE FROM ' . NewsEntity::class . " n WHERE n.page = 'Bans/'")->execute();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testABanStaysUntil12MonthsAfterItEnded(): void
    {
        $running = $this->ban('2026-09-20', ends: '2026-10-26');
        $endedLately = $this->ban('2025-10-01', ends: '2025-10-28');
        $this->ban('2025-09-01', ends: '2025-09-26');
        $liftedLately = $this->ban('2025-11-01', ends: null, lifted: '2025-11-03');
        $this->ban('2025-01-01', ends: null, lifted: '2025-09-20');

        $crawler = $this->client->request('GET', '/bans');

        self::assertResponseIsSuccessful();
        self::assertSame(
            [$running->user->username, $liftedLately->user->username, $endedLately->user->username],
            $crawler->filter('.ban-entry__player')->each(static fn($node): string => $node->text()),
        );
        self::assertSame(['Running', 'Lifted early', 'Ended'], $crawler->filter('.ban-entry .ban-tag')->each(static fn($node): string => $node->text()));
        self::assertStringContainsString('by the League Council', $crawler->filter('.ban-entry')->eq(0)->text());
    }

    public function testALongCallsignBreaksAtItsSeams(): void
    {
        $ban = $this->ban('2026-09-20', ends: '2026-10-26');
        $ban->user->username = 'xX_NightmarePaintballTank_Xx';
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/bans');

        self::assertStringContainsString('Paintball<wbr></wbr>Tank', $crawler->filter('.ban-entry__player')->html());
    }

    public function testTheOldAnnouncementsFollowTheBansOnTheNextPages(): void
    {
        for ($i = 1; $i <= BanController::PAGE_SIZE + 2; ++$i) {
            $this->ban(sprintf('2026-09-%02d', $i), ends: null);
        }
        $this->announcement('Ban: n00bslayer', '2019-06-14');
        $this->announcement('Ban lifted: Rogue_One', '2018-03-02');

        $page2 = $this->client->request('GET', '/bans?page=2');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $page2->filter('.ban-entry'));
        self::assertSame(['Ban: n00bslayer', 'Ban lifted: Rogue_One'], $page2->filter('.ban-announcement h2')->each(static fn($node): string => $node->text()));
        self::assertStringContainsString('by the League Council', $page2->filter('.ban-announcement')->eq(0)->text());
        self::assertStringContainsString('from the old league website', $page2->filter('.ban-announcement')->eq(0)->text());
    }

    public function testSearchEnginesDoNotListIt(): void
    {
        $this->client->request('GET', '/bans');

        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
    }

    public function testWithoutBansTheListSaysSo(): void
    {
        $crawler = $this->client->request('GET', '/bans');

        self::assertStringStartsWith('Who is banned', $crawler->filter('.page-header > .page-lede')->text(), 'the lede of a list page');
        self::assertSame('Nobody is banned, and no ban ended in the last 12 months.', $crawler->filter('main .page-empty')->text());
    }

    public function testAPageBeyondTheLastIsNotFound(): void
    {
        $this->client->request('GET', '/bans?page=2');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheOldAddressLeadsToTheList(): void
    {
        $this->client->request('GET', '/Bans/');

        self::assertResponseRedirects('/bans', 301);
    }

    public function testAnOldBanAnnouncementIsNoNewsEntry(): void
    {
        $announcement = $this->announcement('Ban: n00bslayer', '2019-06-14');

        $this->client->request('GET', sprintf('/news/%d', $announcement->id));

        self::assertResponseStatusCodeSame(404);
    }

    private function ban(string $created, ?string $ends, ?string $lifted = null): UserBanEntity
    {
        $player = new UserEntity();
        $player->username = 'ban-list-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($player);
        $ban = new UserBanEntity($player, 'Reason for ' . $player->username, null, new DateTimeImmutable($created . ' UTC'),
            $ends === null ? null : new DateTimeImmutable($ends . ' UTC'));
        if ($lifted !== null) {
            $ban->lift($player, new DateTimeImmutable($lifted . ' UTC'));
        }
        $this->entityManager->persist($ban);
        $this->entityManager->flush();

        return $ban;
    }

    private function announcement(string $title, string $created): NewsEntity
    {
        $news = new NewsEntity();
        $news->title = $title;
        $news->content = '<p>As decided by the council.</p>';
        $news->rawContent = 'As decided by the council.';
        $news->page = 'Bans/';
        $news->authorOverride = 'council member';
        $news->createdAt = new DateTimeImmutable($created . ' UTC');
        $this->entityManager->persist($news);
        $this->entityManager->flush();

        return $news;
    }
}
