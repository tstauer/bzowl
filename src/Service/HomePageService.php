<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchViewData;
use App\Dto\NewsTeaserViewData;
use App\Entity\MatchEntity;
use App\Entity\NewsEntity;
use App\Repository\MapAliasRepository;
use App\Repository\MatchRepository;
use App\Repository\NewsRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The parts of the home page that are the same for every viewer: the news
 * strip and the latest results. The per-viewer "Your team" block
 * loads on its own (lazy Turbo frame), so this page stays viewer-neutral.
 */
final readonly class HomePageService
{
    /** The legacy news page the home page teases (NewsEntity::$page). */
    public const string NEWS_PAGE = 'news';

    /** Entries after the newest one show only while they are at most this many days old. */
    public const int NEWS_FRESH_DAYS = 14;

    /** The entry title is an <h3>; headings in the entry text start one level below. */
    public const int NEWS_TITLE_LEVEL = 3;

    public function __construct(
        private NewsRepository $newsRepository,
        private ListPaginator $listPaginator,
        private MatchRepository $matchRepository,
        private MatchService $matchService,
        private MapAliasRepository $mapAliasRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The newest news entry, plus the next ones while they are fresh (see
     * keepFresh()), newest first; and the number of all entries (for "All N news").
     *
     * @return array{items: list<NewsTeaserViewData>, total: int}
     */
    public function getNews(int $limit = 3): array
    {
        $list = $this->listPaginator->paginate(
            $this->newsRepository->createLatestListQueryBuilder(self::NEWS_PAGE),
            1,
            $limit,
        );
        if ($list === null) {
            return ['items' => [], 'total' => 0];
        }

        return [
            'items' => array_map($this->toTeaser(...), self::keepFresh($list->items, $this->clock->now())),
            'total' => $list->pagination->total,
        ];
    }

    /**
     * The most recently entered matches, newest entry first (by id, not by
     * kickoff), so a match entered late still shows up. Each names its map.
     *
     * @return list<MatchViewData>
     */
    public function getLatestResults(int $limit = 4): array
    {
        $list = $this->listPaginator->paginate(
            $this->matchRepository->createEntryOrderQueryBuilder(),
            1,
            $limit,
            fetchJoinCollection: true,
        );
        if ($list === null) {
            return [];
        }

        $rules = $this->mapAliasRepository->rules();

        return array_map(
            fn (MatchEntity $match): MatchViewData => $this->matchService->getViewData($match, $match->map === null ? null : $rules->resolve($match->map)),
            $list->items,
        );
    }

    /**
     * The newest entry always; the following ones only while they are at most
     * $days old. Stops at the first stale one (input is newest first).
     *
     * @param list<NewsEntity> $entries newest first
     *
     * @return list<NewsEntity>
     */
    public static function keepFresh(array $entries, DateTimeImmutable $now, int $days = self::NEWS_FRESH_DAYS): array
    {
        $cutoff = $now->modify(sprintf('-%d days', $days));
        $kept = [];
        foreach ($entries as $i => $entry) {
            if ($i > 0 && ($entry->createdAt === null || $entry->createdAt < $cutoff)) {
                break;
            }
            $kept[] = $entry;
        }

        return $kept;
    }

    /**
     * Moves the headings of an entry text below the entry title, so the
     * outline stays right: with an <h3> title, "# Rules" (<h1>) becomes <h4>,
     * capped at <h6>. Only for sanitized HTML, where a "<h" can only be a tag.
     */
    public static function shiftHeadings(string $html, int $titleLevel = self::NEWS_TITLE_LEVEL): string
    {
        return (string) preg_replace_callback(
            '#<(/?)h([1-6])(?=[\s>/])#i',
            static fn (array $m): string => '<' . $m[1] . 'h' . min(6, (int) $m[2] + $titleLevel),
            $html,
        );
    }

    private function toTeaser(NewsEntity $news): NewsTeaserViewData
    {
        return new NewsTeaserViewData(
            (int) $news->id,
            $news->title,
            $news->createdAt ?? new DateTimeImmutable(),
            $news->getAuthorName(),
            self::shiftHeadings($news->content),
        );
    }
}
