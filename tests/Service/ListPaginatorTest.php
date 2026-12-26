<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\ListPageViewData;
use App\Entity\NewsEntity;
use App\Repository\NewsRepository;
use App\Service\ListPaginator;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the one paginator behind every list. The probe list
 * is news under a legacy news page of its own, so its size is fully under the
 * test's control. Each test runs in a transaction rolled back on teardown.
 */
final class ListPaginatorTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private NewsRepository $repository;
    private string $newsPage;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(NewsRepository::class);
        $this->newsPage = 'paginator-test-' . bin2hex(random_bytes(4));
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testPagesSliceTheListInOrder(): void
    {
        $titles = $this->createNews(5);

        $pages = array_map(fn(int $page): array => $this->titlesOn($page, 2), [1, 2, 3]);

        // Newest first, the last page holds the remainder.
        $this->assertSame([[$titles[4], $titles[3]], [$titles[2], $titles[1]], [$titles[0]]], $pages);
    }

    public function testPageCarriesItsArithmetic(): void
    {
        $this->createNews(5);

        $page = $this->paginate(2, 2);

        $this->assertNotNull($page);
        $this->assertSame(2, $page->pagination->page);
        $this->assertSame(2, $page->pagination->perPage);
        $this->assertSame(5, $page->pagination->total);
        $this->assertSame(3, $page->pagination->pageCount());
    }

    /** @return iterable<string, array{int}> */
    public static function provideMissingPages(): iterable
    {
        yield 'page zero' => [0];
        yield 'negative page' => [-1];
        yield 'one past the last page' => [4];
    }

    #[DataProvider('provideMissingPages')]
    public function testPagesOutsideTheListAreNull(int $page): void
    {
        $this->createNews(5);

        $this->assertNull($this->paginate($page, 2));
    }

    public function testEmptyListStillHasPageOne(): void
    {
        $page = $this->paginate(1, 2);

        $this->assertNotNull($page);
        $this->assertSame([], $page->items);
        $this->assertSame(0, $page->pagination->total);
        $this->assertNull($this->paginate(2, 2));
    }

    public function testMapConvertsItemsAndKeepsThePagination(): void
    {
        $titles = $this->createNews(3);

        $page = $this->paginate(1, 2)?->map(static fn(NewsEntity $news): string => strtoupper($news->title));

        $this->assertNotNull($page);
        $this->assertSame([strtoupper($titles[2]), strtoupper($titles[1])], $page->items);
        $this->assertSame(3, $page->pagination->total);
    }

    /** @return ListPageViewData<mixed>|null */
    private function paginate(int $page, int $perPage): ?ListPageViewData
    {
        return (new ListPaginator())->paginate(
            $this->repository->createLatestListQueryBuilder($this->newsPage),
            $page,
            $perPage,
        );
    }

    /** @return list<string> */
    private function titlesOn(int $page, int $perPage): array
    {
        return array_map(static fn(NewsEntity $news): string => $news->title, $this->paginate($page, $perPage)->items);
    }

    /**
     * Creates news one day apart, oldest first.
     *
     * @return list<string> titles, oldest first
     */
    private function createNews(int $count): array
    {
        $titles = [];
        for ($i = 0; $i < $count; $i++) {
            $news = new NewsEntity();
            $news->title = sprintf('%s-%d', $this->newsPage, $i);
            $news->rawContent = 'Probe';
            $news->page = $this->newsPage;
            $news->createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 12:00:00', $i + 1));
            $this->entityManager->persist($news);
            $titles[] = $news->title;
        }
        $this->entityManager->flush();

        return $titles;
    }
}
