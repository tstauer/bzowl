<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\StaticPageLinkViewData;
use App\Dto\StaticPageListEntryViewData;
use App\Dto\StaticPageOlderVersionViewData;
use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\UserEntity;
use App\Exception\StaticPageChangedException;
use App\Repository\UserRepository;
use App\Service\StaticPagesService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The texts the league writes itself, against the real database: what
 * visitors see is in bzowl_static_pages, and every save adds a version.
 */
final class StaticPagesServiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string OLD_HTML = '<p>Be <b>kind</b>.</p>';

    private EntityManagerInterface $entityManager;
    private StaticPagesService $service;
    private UserEntity $admin;

    protected function setUp(): void
    {
        self::mockTime('2027-03-01 18:00:00 UTC');
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        // As on MySQL. SQLite takes this only outside a transaction.
        $this->entityManager->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->entityManager->beginTransaction();
        $this->service = self::getContainer()->get(StaticPagesService::class);
        $this->admin = self::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testMarkdownIsSavedAsCleanHtmlWithAuthorAndTime(): void
    {
        $this->service->save('/Rules/', "# Teams\n\nBe **kind**. <script>alert(1)</script>", $this->admin, 0);

        self::assertSame("<h1>Teams</h1>\n<p>Be <strong>kind</strong>. </p>", $this->service->getContent('/Rules/'));
        self::assertSame([[
            'page' => '/Rules/',
            'number' => 1,
            'raw_content' => "# Teams\n\nBe **kind**. <script>alert(1)</script>",
            'content' => "<h1>Teams</h1>\n<p>Be <strong>kind</strong>. </p>",
            'author_id' => $this->admin->id,
            'created_at' => '2027-03-01 18:00:00',
        ]], $this->versions());
        $page = $this->entityManager->getRepository(StaticPagesEntity::class)->findOneBy(['page' => '/Rules/']);
        self::assertSame($this->admin->id, $page->getAuthor());
        self::assertEquals(new DateTimeImmutable('2027-03-01 18:00:00 UTC'), $page->getLastModified());
    }

    /** The sanitizer cuts a text after 20,000 bytes unless told otherwise. */
    public function testALongTextKeepsItsLastLine(): void
    {
        $this->service->save('/Rules/', str_repeat("A match counts when both teams agreed on it.\n\n", 1000) . 'The last line.', $this->admin, 0);

        self::assertStringEndsWith('<p>The last line.</p>', $this->service->getContent('/Rules/'));
    }

    public function testALinkToAnEmailAddressStays(): void
    {
        $this->service->save('/Contact/', '[Write to us](mailto:league@example.org)', $this->admin, 0);

        self::assertSame('<p><a href="mailto:league&#64;example.org">Write to us</a></p>', $this->service->getContent('/Contact/'));
    }

    #[TestWith([''])]
    #[TestWith(["  \n"])]
    #[TestWith(['![Banner](/banner.png)'])]
    #[TestWith(['&nbsp;'])]
    public function testNothingLeftToReadIsSavedAsEmpty(string $markdown): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);

        $this->service->save('/Rules/', $markdown, $this->admin, 1);

        self::assertSame('', $this->service->getContent('/Rules/'));
        self::assertSame(['Be kind.', ''], array_column($this->versions(), 'raw_content'));
    }

    public function testTheSameTextAddsNothing(): void
    {
        $this->service->save('/Rules/', "Be kind.\nBe fair.", $this->admin, 0);
        self::mockTime('2027-03-02 18:00:00 UTC');

        $this->service->save('/Rules/', "Be kind.\r\nBe fair.", $this->admin, 1);

        self::assertCount(1, $this->versions());
        self::assertSame('2027-03-01 18:00:00', $this->entityManager->getConnection()->fetchOne("SELECT last_modified FROM bzowl_static_pages WHERE page = '/Rules/'"));
    }

    public function testAnEmptyPageSavedEmptyStoresNothing(): void
    {
        $this->service->save('/Rules/', '', $this->admin, 0);

        self::assertSame([], $this->versions());
        self::assertSame(0, $this->entityManager->getConnection()->fetchOne("SELECT COUNT(*) FROM bzowl_static_pages WHERE page = '/Rules/'"));
    }

    public function testTheSameTextBringsBackOneEmptiedInTheDatabase(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->changeInTheDatabase('/Rules/', '');

        $this->service->save('/Rules/', 'Be kind.', $this->admin, 1);

        self::assertSame('<p>Be kind.</p>', $this->service->getContent('/Rules/'));
        self::assertSame([1, 2], array_column($this->versions(), 'number'));
    }

    public function testATextOfTheOldWebsiteIsKnownAndItsBbcodeIsNotRead(): void
    {
        $this->persistOldText('/Rules/');

        $page = $this->service->findForEdit('/Rules/');

        self::assertTrue($page->isOldText);
        self::assertSame(self::OLD_HTML, $page->content);
        self::assertSame('', $page->markdown);
        self::assertSame(0, $page->number);
    }

    public function testTheFirstSaveKeepsTheOldTextAsAVersion(): void
    {
        $this->persistOldText('/Rules/');

        $this->service->save('/Rules/', 'Be fair.', $this->admin, 0);

        self::assertSame([
            // The author of the old website has another id here, so none is named.
            ['page' => '/Rules/', 'number' => 1, 'raw_content' => '', 'content' => self::OLD_HTML, 'author_id' => null, 'created_at' => '2014-03-03 12:00:00'],
            ['page' => '/Rules/', 'number' => 2, 'raw_content' => 'Be fair.', 'content' => '<p>Be fair.</p>', 'author_id' => $this->admin->id, 'created_at' => '2027-03-01 18:00:00'],
        ], $this->versions());
        $page = $this->service->findForEdit('/Rules/');
        self::assertFalse($page->isOldText);
        self::assertSame('Be fair.', $page->markdown);
        self::assertSame(2, $page->number);
    }

    public function testATextChangedInTheDatabaseIsAnOldTextAgainAndKept(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->changeInTheDatabase('/Rules/', '<p>Be quick.</p>');
        self::assertTrue($this->service->findForEdit('/Rules/')->isOldText);

        $this->service->save('/Rules/', 'Be fair.', $this->admin, 1);

        self::assertSame(['<p>Be kind.</p>', '<p>Be quick.</p>', '<p>Be fair.</p>'], array_column($this->versions(), 'content'));
        self::assertNull($this->versions()[1]['author_id']);
    }

    /** MySQL calls "Kind" and "kind" the same; the text is compared here. */
    public function testATextChangedOnlyInItsCaseIsAnOldText(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->changeInTheDatabase('/Rules/', '<p>Be Kind.</p>');

        self::assertTrue($this->service->findForEdit('/Rules/')->isOldText);
    }

    public function testASaveFromAnOlderVersionChangesNothing(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->service->save('/Rules/', 'Be fair.', $this->admin, 1);

        try {
            $this->service->save('/Rules/', 'Be quick.', $this->admin, 1);
            self::fail('The other text must not be lost.');
        } catch (StaticPageChangedException) {
        }

        self::assertSame('<p>Be fair.</p>', $this->service->getContent('/Rules/'));
        self::assertCount(2, $this->versions());
    }

    public function testASaveOfAPageThatHadNoTextWhenOpenedChangesNothing(): void
    {
        $this->service->save('/FAQ/', 'Ask us.', $this->admin, 0);

        $this->expectException(StaticPageChangedException::class);

        $this->service->save('/FAQ/', 'Ask them.', $this->admin, 0);
    }

    /** A double press, or a retry after a lost answer. */
    public function testTheSameTextSentTwiceIsNoConflict(): void
    {
        $this->service->save('/Rules/', "Be kind.\nBe fair.", $this->admin, 0);
        $this->service->save('/Rules/', "Be kind.\r\nBe fair.", $this->admin, 0);

        self::assertCount(1, $this->versions());
    }

    public function testAConflictNamesTheOtherAdminAndTheChangedLines(): void
    {
        $this->service->save('/Rules/', "Be kind.\n\nBe fair.\n\nBe quick.", $this->admin, 0);
        $this->service->save('/Rules/', "Be kind.\n\nBe fair!\n\nBe quick.", $this->admin, 1);

        $conflict = $this->service->conflict('/Rules/', 1);

        self::assertSame(2, $conflict->number);
        self::assertSame('admin1', $conflict->authorName);
        self::assertEquals(new DateTimeImmutable('2027-03-01 18:00:00 UTC'), $conflict->savedAt);
        self::assertSame("Be kind.\n\nBe fair!\n\nBe quick.", $conflict->markdown);
        self::assertTrue($conflict->isCompared);
        self::assertSame(['Be fair!'], $conflict->newLines);
        self::assertSame(['Be fair.'], $conflict->goneLines);
    }

    public function testAConflictAfterAnOldTextComparesNothing(): void
    {
        $this->persistOldText('/Rules/');
        $this->service->save('/Rules/', 'Be fair.', $this->admin, 0);

        self::assertFalse($this->service->conflict('/Rules/', 0)->isCompared);
    }

    /** The admin saw the text changed by hand, not version 1. */
    public function testAConflictAfterATextChangedInTheDatabaseComparesNothing(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->changeInTheDatabase('/Rules/', '<p>Be quick.</p>');
        $this->service->save('/Rules/', 'Be fair.', $this->admin, 1);

        self::assertFalse($this->service->conflict('/Rules/', 1)->isCompared);
    }

    #[TestWith(['/Rules/', 'Rules', '/Rules/'])]
    #[TestWith(['/faq/', 'FAQ', '/FAQ/'])]
    #[TestWith(['faq', 'FAQ', '/FAQ/'])]
    #[TestWith(['/', 'Home', '/'])]
    #[TestWith(['', 'Home', '/'])]
    public function testRulesFaqAndHomeExistWithoutARow(string $address, string $title, string $stored): void
    {
        $page = $this->service->find($address);

        self::assertSame($title, $page->title);
        self::assertSame($stored, $page->address);
        self::assertSame('', $page->content);
    }

    public function testAnAddressOfAnotherPartOfTheOldWebsiteIsNoPage(): void
    {
        $this->entityManager->persist((new PathEntity())->setRequestPath('/PM/')->setTitle('Mail')->setAddon('pmSystem'));
        $this->entityManager->flush();

        self::assertNull($this->service->find('/PM/'));
        self::assertNull($this->service->find('/Nowhere/'));
    }

    public function testAStoredAddressInAnotherCaseIsTheSamePage(): void
    {
        $this->persistPath('/rules/', 'Our rules');

        $this->service->save('/rules/', 'Be kind.', $this->admin, 0);

        self::assertSame('/rules/', $this->service->find('/Rules/')->address);
        self::assertSame('<p>Be kind.</p>', $this->service->getContent('/RULES/'));
        self::assertSame(
            [['/rules/', 'Our rules', true], ['/FAQ/', 'FAQ', false]],
            array_map(static fn(StaticPageLinkViewData $link): array => [$link->address, $link->title, $link->hasText], $this->service->links(true)),
        );
        self::assertSame(['Home', 'Our rules', 'FAQ'], array_column($this->service->list(), 'title'));
    }

    public function testLinksLeaveOutHomeAndForVisitorsEmptyPages(): void
    {
        $this->persistPath('/links/', 'links');
        $this->persistPath('/Contact/', 'Contact');
        $this->persistPath('/Empty/', 'Empty');
        foreach (['/', '/links/', '/Contact/', '/FAQ/'] as $address) {
            $this->service->save($address, 'A text.', $this->admin, 0);
        }

        self::assertSame(['FAQ', 'Contact', 'links'], array_column($this->service->links(false), 'title'));
        self::assertSame(['Rules', 'FAQ', 'Contact', 'Empty', 'links'], array_column($this->service->links(true), 'title'));
    }

    public function testTheListTellsStateDateAndAuthor(): void
    {
        $this->persistPath('/Old/', 'Old');
        $this->persistOldText('/Old/');
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->service->save('/FAQ/', 'Ask us.', $this->admin, 0);
        self::mockTime('2027-03-05 18:00:00 UTC');
        $this->service->save('/FAQ/', '', $this->admin, 1);

        self::assertSame([
            ['/', 'Home', false, false, null, null],
            ['/Rules/', 'Rules', true, false, '2027-03-01', 'admin1'],
            ['/FAQ/', 'FAQ', false, false, '2027-03-05', 'admin1'],
            ['/Old/', 'Old', true, true, '2014-03-03', null],
        ], array_map(static fn(StaticPageListEntryViewData $entry): array => [
            $entry->address, $entry->title, $entry->hasText, $entry->isOldText, $entry->lastChange?->format('Y-m-d'), $entry->authorName,
        ], $this->service->list()));
    }

    /** Whoever changed it in the database is not the author of the version before. */
    public function testATextEmptiedInTheDatabaseNamesNobody(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->changeInTheDatabase('/Rules/', '');

        self::assertNull($this->service->list()[1]->authorName);
    }

    public function testARenameMovesThePageItsTextAndItsVersions(): void
    {
        $this->persistPath('/Map-list/', 'Map list');
        $this->service->save('/Map-list/', 'Two maps.', $this->admin, 0);
        $this->service->save('/Map-list/', 'Three maps.', $this->admin, 1);

        $this->service->rename('/Map-list/', '/Maps/', 'Our maps');
        $this->entityManager->clear();

        self::assertNull($this->service->find('/Map-list/'));
        $page = $this->service->find('/Maps/');
        self::assertSame(['/Maps/', 'Our maps', '<p>Three maps.</p>'], [$page->address, $page->title, $page->content]);
        self::assertSame([['/Maps/', 1], ['/Maps/', 2]], array_map(static fn(array $row): array => [$row['page'], $row['number']], $this->versions()));
        self::assertFalse($this->service->findForEdit('/Maps/')->isOldText);
    }

    public function testARenameCanChangeOnlyTheCase(): void
    {
        $this->persistPath('/map-list/', 'Map list');
        $this->service->save('/map-list/', 'Two maps.', $this->admin, 0);

        $this->service->rename('/map-list/', '/Map-List/', 'Map list');
        $this->entityManager->clear();

        self::assertSame('/Map-List/', $this->service->find('/map-list/')->address);
        self::assertSame(['/Map-List/'], array_column($this->versions(), 'page'));
    }

    public function testRulesGetTheirRowWhenTheyAreRenamed(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);

        $this->service->rename('/Rules/', '/Rules/', 'League rules');
        $this->service->rename('/Rules/', '/Rules/', 'The rules');
        $this->entityManager->clear();

        self::assertSame('The rules', $this->service->find('/Rules/')->title);
        self::assertSame('<p>Be kind.</p>', $this->service->getContent('/Rules/'));
        self::assertSame(1, $this->entityManager->getConnection()->fetchOne("SELECT COUNT(*) FROM bzowl_cms_paths WHERE request_path = '/Rules/'"));
    }

    /** The last of the three tables refuses, so the other two must not have changed. */
    public function testARenameThatFailsChangesNothing(): void
    {
        $this->persistPath('/Map-list/', 'Map list');
        $this->service->save('/Map-list/', 'Two maps.', $this->admin, 0);
        $this->service->save('/Maps/', 'A leftover.', $this->admin, 0);

        try {
            $this->service->rename('/Map-list/', '/Maps/', 'Our maps');
            self::fail('Both have a version 1.');
        } catch (UniqueConstraintViolationException) {
        }
        $this->entityManager->clear();

        self::assertSame('Map list', $this->service->find('/Map-list/')->title);
        self::assertSame('<p>Two maps.</p>', $this->service->getContent('/Map-list/'));
    }

    public function testDeletingAPageRemovesItsTextAndVersionsInAnyCaseAndNoOthers(): void
    {
        $this->persistPath('/Winter-cup/', 'Winter cup');
        $this->service->save('/winter-cup/', 'Eight teams.', $this->admin, 0);
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);

        $this->service->delete('/Winter-cup/');
        $this->entityManager->clear();

        self::assertNull($this->service->find('/Winter-cup/'));
        self::assertSame('', $this->service->getContent('/Winter-cup/'));
        self::assertSame(['/Rules/'], array_column($this->versions(), 'page'));
        self::assertSame('<p>Be kind.</p>', $this->service->getContent('/Rules/'));
    }

    /** The form was open while the page was deleted and added again. */
    public function testASaveAtAnAddressUsedAgainIsNoConflict(): void
    {
        $this->service->save('/Maps/', 'Two maps.', $this->admin, 5);

        self::assertSame('<p>Two maps.</p>', $this->service->getContent('/Maps/'));
        self::assertSame([1], array_column($this->versions(), 'number'));
    }

    public function testOlderVersionsLeaveOutTheCurrentTextAndEmptyOnes(): void
    {
        $this->persistOldText('/Rules/');
        $this->service->save('/Rules/', 'Be fair.', $this->admin, 0);
        self::mockTime('2027-03-02 18:00:00 UTC');
        $this->service->save('/Rules/', '', $this->admin, 2);
        $this->service->save('/Rules/', 'Be quick.', $this->admin, 3);

        self::assertSame(
            [[2, '2027-03-01', 'admin1', false], [1, '2014-03-03', null, true]],
            $this->olderVersions('/Rules/'),
        );
    }

    /** Emptied here or in the database: the text visitors no longer see can come back. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testAnEmptiedPageListsItsLastText(bool $inTheDatabase): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        if ($inTheDatabase) {
            $this->changeInTheDatabase('/Rules/', '');
        } else {
            $this->service->save('/Rules/', '', $this->admin, 1);
        }

        self::assertSame([1], array_column($this->olderVersions('/Rules/'), 0));
    }

    public function testBesideATextChangedInTheDatabaseTheLastVersionIsAnOlderOne(): void
    {
        $this->service->save('/Rules/', 'Be kind.', $this->admin, 0);
        $this->changeInTheDatabase('/Rules/', '<p>Be quick.</p>');

        self::assertSame([1], array_column($this->olderVersions('/Rules/'), 0));
    }

    /** @return list<array{int, string, string|null, bool}> */
    private function olderVersions(string $address): array
    {
        return array_map(
            static fn(StaticPageOlderVersionViewData $version): array => [$version->number, $version->savedAt->format('Y-m-d'), $version->authorName, $version->isOldText],
            $this->service->olderVersions($address, $this->service->findForEdit($address)),
        );
    }

    /** @return list<array<string, mixed>> */
    private function versions(): array
    {
        return $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT page, number, raw_content, content, author_id, created_at FROM bzowl_static_page_version ORDER BY page, number',
        );
    }

    private function changeInTheDatabase(string $address, string $html): void
    {
        $this->entityManager->getConnection()->update('bzowl_static_pages', ['content' => $html], ['page' => $address]);
        $this->entityManager->clear();
        $this->admin = self::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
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
        $page->setContent(self::OLD_HTML);
        $page->setRawContent('Be [b]kind[/b].');
        // An account of the old website, unknown here.
        $page->setAuthor(987654);
        $page->setLastModified(new DateTimeImmutable('2014-03-03 12:00:00 UTC'));
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }
}
