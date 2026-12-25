<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\StaticPageConflictViewData;
use App\Dto\StaticPageEditViewData;
use App\Dto\StaticPageLinkViewData;
use App\Dto\StaticPageListEntryViewData;
use App\Dto\StaticPageOlderVersionViewData;
use App\Dto\StaticPageVersionViewData;
use App\Dto\StaticPageViewData;
use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\StaticPageVersionEntity;
use App\Entity\UserEntity;
use App\Enum\FixedPageEnum;
use App\Exception\StaticPageChangedException;
use App\Repository\PathRepository;
use App\Repository\StaticPagesRepository;
use App\Repository\StaticPageVersionRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The texts the league writes itself: the home text, "Rules", "FAQ", and the
 * pages of the old website (docs/domain/static-pages.md).
 *
 * Visitors see bzowl_static_pages. Every save also adds a version; its number
 * tells whether another admin saved in the meantime.
 */
final readonly class StaticPagesService
{
    /** The address of the home text. */
    public const string HOME = '/';

    private const string ADDON = 'staticPageEditor';

    public function __construct(
        private StaticPagesRepository $repository,
        private StaticPageVersionRepository $versionRepository,
        private PathRepository $pathRepository,
        private StaticPageRenderer $renderer,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function getContent(string $address): string
    {
        return $this->repository->findByAddress($address)?->getContent() ?? '';
    }

    /** The page at an address in any case, with or without the slashes at its ends; null when there is none. */
    public function find(string $address): ?StaticPageViewData
    {
        $name = trim($address, '/');
        if ($name === '') {
            return new StaticPageViewData(self::HOME, 'Home', $this->getContent(self::HOME));
        }

        $path = $this->pathRepository->findByRequestPath('/' . $name . '/');
        if ($path !== null) {
            return $path->getAddon() === self::ADDON
                ? new StaticPageViewData($path->getRequestPath(), $path->getTitle(), $this->getContent($path->getRequestPath()))
                : null;
        }

        $page = FixedPageEnum::tryFromAddress('/' . $name . '/');

        return $page === null ? null : new StaticPageViewData($page->value, $page->title(), $this->getContent($page->value));
    }

    public function findForEdit(string $address): StaticPageEditViewData
    {
        $content = $this->getContent($address);
        $latest = $this->versionRepository->findLatest($address);
        $isOldText = self::isOldText($content, $latest);

        return new StaticPageEditViewData(
            $isOldText ? '' : $latest->markdown ?? '',
            $content,
            $latest->number ?? 0,
            $isOldText,
        );
    }

    /**
     * @param string $address      as find() returned it
     * @param int    $openedNumber the version the admin started from (StaticPageEditViewData::$number)
     *
     * @throws StaticPageChangedException when another admin saved a different text in the meantime
     */
    public function save(string $address, string $markdown, UserEntity $author, int $openedNumber): void
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        $content = $this->renderer->render($markdown);
        if ($content === '') {
            $markdown = '';
        }

        $page = $this->repository->findByAddress($address);
        $shown = $page?->getContent() ?? '';
        $latest = $this->versionRepository->findLatest($address);

        // Nothing changed, or the same form came twice.
        if (($latest->markdown ?? '') === $markdown && ($latest->content ?? '') === $shown) {
            return;
        }
        $number = $latest->number ?? 0;
        // Without a version there is no other admin's text: the page was deleted and added again.
        if ($latest !== null && $number !== $openedNumber) {
            throw new StaticPageChangedException();
        }

        if (self::isOldText($shown, $latest)) {
            // Its author has another id here, so none is named.
            $this->entityManager->persist(new StaticPageVersionEntity($address, ++$number, '', $shown, null, $page->getLastModified()));
        }
        $now = $this->clock->now();
        $this->entityManager->persist(new StaticPageVersionEntity($address, ++$number, $markdown, $content, $author, $now));

        if ($page === null) {
            $page = new StaticPagesEntity();
            $page->setPage($address);
            $this->entityManager->persist($page);
        }
        $page->setRawContent($markdown);
        $page->setContent($content);
        $page->setAuthor((int) $author->id);
        $page->setLastModified($now);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Another admin saved at the same moment. The entity manager is closed now, so only read.
            if ($this->versionRepository->findLatest($address)?->markdown !== $markdown) {
                throw new StaticPageChangedException(previous: $exception);
            }
        }
    }

    public function add(string $address, string $title): void
    {
        $this->entityManager->persist((new PathEntity())->setRequestPath($address)->setTitle($title)->setAddon(self::ADDON));
        $this->entityManager->flush();
    }

    /** The new address may be the old one, for a new title. App\Service\StaticPageAddressChecker says which are free. */
    public function rename(string $address, string $newAddress, string $title): void
    {
        $hasRow = $this->pathRepository->findByRequestPath($address) !== null;

        $this->entityManager->getConnection()->transactional(static function (Connection $connection) use ($address, $newAddress, $title, $hasRow): void {
            $values = ['new' => $newAddress, 'old' => mb_strtolower($address)];
            if ($hasRow) {
                $connection->executeStatement('UPDATE bzowl_cms_paths SET request_path = :new, title = :title WHERE LOWER(request_path) = :old', [...$values, 'title' => $title]);
            } else {
                // "Rules" and "FAQ" exist without one.
                $connection->insert('bzowl_cms_paths', ['request_path' => $newAddress, 'title' => $title, 'addon' => self::ADDON]);
            }
            $connection->executeStatement('UPDATE bzowl_static_pages SET page = :new WHERE LOWER(page) = :old', $values);
            $connection->executeStatement('UPDATE bzowl_static_page_version SET page = :new WHERE LOWER(page) = :old', $values);
        });
    }

    /** With its text and all versions, for good. */
    public function delete(string $address): void
    {
        $this->entityManager->getConnection()->transactional(static function (Connection $connection) use ($address): void {
            $values = ['address' => mb_strtolower($address)];
            $connection->executeStatement('DELETE FROM bzowl_cms_paths WHERE LOWER(request_path) = :address', $values);
            $connection->executeStatement('DELETE FROM bzowl_static_pages WHERE LOWER(page) = :address', $values);
            $connection->executeStatement('DELETE FROM bzowl_static_page_version WHERE LOWER(page) = :address', $values);
        });
    }

    /**
     * The saved texts visitors do not see now, the newest first.
     *
     * @return list<StaticPageOlderVersionViewData>
     */
    public function olderVersions(string $address, StaticPageEditViewData $current): array
    {
        $showsLatest = $current->content !== '' && !$current->isOldText;

        return array_values(array_filter(
            $this->versionRepository->findAllWithText($address),
            static fn(StaticPageOlderVersionViewData $version): bool => !$showsLatest || $version->number !== $current->number,
        ));
    }

    public function findVersion(string $address, int $number): ?StaticPageVersionViewData
    {
        return $this->versionRepository->findByNumber($address, $number);
    }

    /** What to show an admin whose save was refused. */
    public function conflict(string $address, int $openedNumber): StaticPageConflictViewData
    {
        $latest = $this->versionRepository->findLatest($address)
            ?? throw new LogicException(sprintf('"%s" has no version another admin could have saved.', $address));
        $opened = $this->versionRepository->findByNumber($address, $openedNumber);
        // The old text was on the page when it was opened, and became the next version with the other save.
        $openedOldText = $this->versionRepository->findByNumber($address, $openedNumber + 1)?->isOldText() ?? false;
        $isCompared = $opened !== null && !$openedOldText;

        return new StaticPageConflictViewData(
            $latest->number,
            $latest->authorName,
            $latest->savedAt,
            $latest->markdown,
            $isCompared,
            $isCompared ? self::linesOnlyIn($latest->markdown, $opened->markdown) : [],
            $isCompared ? self::linesOnlyIn($opened->markdown, $latest->markdown) : [],
        );
    }

    /**
     * For the footer of every page, "Rules" and "FAQ" first, the others by title.
     *
     * @return list<StaticPageLinkViewData>
     */
    #[AsTwigFunction('static_page_links')]
    public function links(bool $withEmpty): array
    {
        $rows = $this->repository->findPagesAndTexts();
        $titles = $withText = [];
        foreach ($rows as ['address' => $address, 'title' => $title]) {
            if ($title === null) {
                $withText[mb_strtolower($address)] = true;
            } else {
                $titles[mb_strtolower($address)] ??= [$address, $title];
            }
        }
        // The home page has its own link, on top.
        unset($titles[self::HOME]);

        $fixed = [];
        foreach (FixedPageEnum::cases() as $page) {
            $key = mb_strtolower($page->value);
            $fixed[$key] = $titles[$key] ?? [$page->value, $page->title()];
        }
        $others = array_diff_key($titles, $fixed);
        uasort($others, static fn(array $a, array $b): int => strnatcasecmp($a[1], $b[1]));

        $links = [];
        foreach ([...$fixed, ...$others] as $key => [$address, $title]) {
            if ($withEmpty || isset($withText[$key])) {
                $links[] = new StaticPageLinkViewData($address, $title, isset($withText[$key]));
            }
        }

        return $links;
    }

    /**
     * For the overview: the home text, then the pages in the order of links().
     *
     * @return list<StaticPageListEntryViewData>
     */
    public function list(): array
    {
        $rows = $versions = [];
        foreach ($this->repository->findBy([], ['id' => 'ASC']) as $row) {
            $rows[mb_strtolower($row->getPage())] ??= $row;
        }
        foreach ($this->versionRepository->findLatestOfEachPage() as $version) {
            $versions[mb_strtolower($version->page)] = $version;
        }

        $entries = [];
        foreach ([new StaticPageLinkViewData(self::HOME, 'Home', false), ...$this->links(true)] as $link) {
            $key = mb_strtolower($link->address);
            $row = $rows[$key] ?? null;
            $latest = $versions[$key] ?? null;
            $content = $row?->getContent() ?? '';
            $entries[] = new StaticPageListEntryViewData(
                $link->address,
                $link->title,
                $content !== '',
                self::isOldText($content, $latest),
                $row?->getLastModified(),
                // Whoever changed the text in the database since is not known.
                $latest?->content === $content ? $latest->authorName : null,
            );
        }

        return $entries;
    }

    /** Compared here: MySQL ignores case. */
    private static function isOldText(string $content, ?StaticPageVersionViewData $latest): bool
    {
        return $content !== '' && $content !== $latest?->content;
    }

    /** @return list<string> without blank lines */
    public static function linesOnlyIn(string $text, string $other): array
    {
        return array_values(array_filter(
            array_diff(explode("\n", $text), explode("\n", $other)),
            static fn(string $line): bool => trim($line) !== '',
        ));
    }
}
