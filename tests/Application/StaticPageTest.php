<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** A page from the database (rules, FAQ) looks like every other page: its title, then its text on a card. */
final class StaticPageTest extends WebTestCase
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

    public function testThePageHasItsTitleAndItsTextBelow(): void
    {
        $this->persistPage('/test-rules/', 'Rules & fair play', '<h1>Matches</h1><p>Be <b>kind</b>.</p>');

        $crawler = $this->client->request('GET', '/test-rules/');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Rules & fair play');
        self::assertSame(['Rules & fair play'], $crawler->filter('h1')->each(static fn($title): string => $title->text()));
        // The text's own headings go below the title.
        self::assertSame('<h2>Matches</h2><p>Be <b>kind</b>.</p>', trim($crawler->filter('main .card .user-content')->html()));
        self::assertSelectorNotExists('main .page-empty');
    }

    public function testAPageWithoutATextSaysSo(): void
    {
        $this->persistPage('/test-links/', 'Links', null);

        $this->client->request('GET', '/test-links/');

        self::assertSelectorTextSame('h1', 'Links');
        self::assertSelectorTextSame('main p.page-empty', 'Nothing on this page yet.');
        self::assertSelectorNotExists('main .user-content');
    }

    private function persistPage(string $path, string $title, ?string $html): void
    {
        $this->entityManager->persist((new PathEntity())->setRequestPath($path)->setTitle($title));
        if ($html !== null) {
            $page = new StaticPagesEntity();
            $page->setPage($path);
            $page->setContent($html);
            $page->setLastModified(new DateTimeImmutable());
            $this->entityManager->persist($page);
        }
        $this->entityManager->flush();
    }
}
