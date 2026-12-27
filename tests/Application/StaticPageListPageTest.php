<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Repository\UserRepository;
use App\Service\StaticPagesService;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/** The overview of the texts the league writes itself, for admins. StaticPageEditPageTest: nobody else gets in. */
final class StaticPageListPageTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        static::mockTime('2027-03-01 18:00:00 UTC');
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

    public function testEachPageTellsItsStateDateAndAuthor(): void
    {
        $this->write('/Rules/', 'Be kind.');
        $this->persistPath('/Links/', 'Links');
        $this->persistOldText('/Links/');
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', '/pages');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Pages · BZOWL');
        self::assertSame([
            ['Home', 'Empty: the standard sentence shows', '–', 'Never', '–'],
            ['Rules', '', '2027-03-01', '2027-03-01', 'admin1'],
            ['FAQ', 'Empty: only admins see the link', '–', 'Never', '–'],
            ['Links', 'Text from the old website', '2014-03-03', '2014-03-03', '–'],
        ], $crawler->filter('table.league-pages tbody tr')->each(static fn(Crawler $row): array => [
            $row->filter('th a')->first()->text(),
            $row->filter('.league-pages__state')->text(''),
            substr((string) ($row->filter('.row-meta time')->count() ? $row->filter('.row-meta time')->attr('datetime') : '–'), 0, 10),
            $row->filter('td')->eq(0)->filter('time')->count() ? substr((string) $row->filter('td time')->attr('datetime'), 0, 10) : trim($row->filter('td')->eq(0)->text()),
            trim($row->filter('td')->eq(1)->text()),
        ]));
        self::assertSame('/pages/add', $crawler->filter('.page-header a.btn--primary')->attr('href'));
        // Under the name on phones, in a column of its own where there is room.
        foreach (['th .row-action', 'td.col-wide .table__actions'] as $place) {
            self::assertSame([
                [['/pages/edit', 'Edit welcome text']],
                [['/pages/edit/Rules/', 'Edit Rules'], ['/pages/rename/Rules/', 'Rename Rules']],
                [['/pages/edit/FAQ/', 'Edit FAQ'], ['/pages/rename/FAQ/', 'Rename FAQ']],
                [['/pages/edit/Links/', 'Edit Links'], ['/pages/rename/Links/', 'Rename Links'], ['/pages/delete/Links/', 'Delete Links']],
            ], $crawler->filter('table.league-pages tbody tr')->each(static fn(Crawler $row): array => $row->filter($place . ' a')->each(
                static fn(Crawler $link): array => [$link->attr('href'), $link->attr('aria-label')],
            )), $place);
        }
        self::assertSame(['/', '/Rules/', '/FAQ/', '/Links/'], $crawler->filter('table.league-pages th > a')->each(static fn(Crawler $link): string => (string) $link->attr('href')));
    }

    public function testMorePagesAskNoMoreQueries(): void
    {
        $this->client->request('GET', '/login/test/admin1');
        $this->write('/Rules/', 'Be kind.');
        $few = $this->queryCount();
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->persistPath("/$name/", $name);
            $this->write("/$name/", 'A text.');
        }

        self::assertSame($few, $this->queryCount());
    }

    private function queryCount(): int
    {
        $this->entityManager->clear();
        $this->client->enableProfiler();
        $this->client->request('GET', '/pages');
        self::assertResponseIsSuccessful();

        $queries = $this->client->getProfile()->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $queries);

        return $queries->getQueryCount();
    }

    private function write(string $address, string $markdown): void
    {
        $admin = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
        static::getContainer()->get(StaticPagesService::class)->save($address, $markdown, $admin, 0);
    }

    private function persistPath(string $address, string $title): void
    {
        $this->entityManager->persist((new PathEntity())->setRequestPath($address)->setTitle($title));
        $this->entityManager->flush();
    }

    private function persistOldText(string $address): void
    {
        $page = new StaticPagesEntity();
        $page->setPage($address);
        $page->setContent('<p>Old.</p>');
        $page->setLastModified(new DateTimeImmutable('2014-03-03 12:00:00 UTC'));
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }
}
