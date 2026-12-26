<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\NewsEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * News content is user-written HTML (rendered from Markdown). It must sit in a
 * .user-content wrapper, or the global list reset strips bullets and
 * indentation from its lists.
 */
final class NewsPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entry created
        // below lives only inside the transaction rolled back on teardown.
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

    public function testNewsListWrapsEntryContentInUserContent(): void
    {
        $news = $this->persistNewsWithList();

        $crawler = $this->client->request('GET', '/news');

        self::assertResponseIsSuccessful();
        $link = $crawler->filter(sprintf('.news-entry__title a[href="/news/%d"]', $news->id));
        self::assertCount(1, $link);
        $list = $link->closest('article')->filter('.user-content ul li');
        self::assertSame(['Register your team', 'Schedule your matches'], $list->each(static fn($li): string => $li->text()));
    }

    public function testNewsDetailWrapsContentInUserContent(): void
    {
        $news = $this->persistNewsWithList();

        $crawler = $this->client->request('GET', sprintf('/news/%d', $news->id));

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.news-entry__text.user-content ul li'));
    }

    /** Headings an author writes stand below the entry's title, in size and in the outline. */
    public function testHeadingsInTheTextComeBelowTheTitle(): void
    {
        $news = $this->persistNewsWithList();
        $news->rawContent = "# Rules\n\nText.\n\n## Details\n";
        $this->entityManager->flush();

        $entry = $this->client->request('GET', '/news')->filter(sprintf('.news-entry__title a[href="/news/%d"]', $news->id))->closest('article');
        self::assertNotNull($entry);
        self::assertSame(['h2', 'h3', 'h4'], $entry->filter('h1, h2, h3, h4, h5, h6')->each(static fn($h): string => $h->nodeName()));

        $page = $this->client->request('GET', sprintf('/news/%d', $news->id))->filter('article');
        self::assertSame(['h1', 'h2', 'h3'], $page->filter('h1, h2, h3, h4, h5, h6')->each(static fn($h): string => $h->nodeName()));
        // Without an author the date stands alone.
        self::assertStringEndsWith('UTC', trim($page->filter('.news-entry__meta')->text()));
    }

    private function persistNewsWithList(): NewsEntity
    {
        $news = new NewsEntity();
        $news->title = 'news-page-test-' . bin2hex(random_bytes(6));
        $news->rawContent = "The new season starts next week.\n\n- Register your team\n- Schedule your matches\n";

        $this->entityManager->persist($news);
        $this->entityManager->flush();

        return $news;
    }
}
