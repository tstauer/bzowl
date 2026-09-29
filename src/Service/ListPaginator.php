<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ListPageViewData;
use App\Dto\PaginationViewData;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Loads one page of a list. Every paginated list (players, matches, news)
 * uses this class. The repository only builds the sorted query; this class
 * counts the items, checks the page number, and loads the page.
 *
 * Why Doctrine's Paginator: some list queries load related rows in the same
 * query, e.g. each match together with its two results. The database then
 * returns one row per result, not one row per match. A plain LIMIT 50 would
 * count those rows and return only about 25 matches. $fetchJoinCollection
 * fixes this: it first picks the ids of the 50 matches for the page, then
 * loads those matches with all their related rows.
 */
final readonly class ListPaginator
{
    /**
     * One page of the list, or null when the page does not exist: a page
     * number below 1 or above the last page (e.g. page 5 of a 4-page list).
     * An empty list still has page 1, which comes back with no items. Callers
     * turn null into a 404 response.
     *
     * The query must be sorted, and the sort must end with a unique column
     * such as the id. Otherwise two items with the same date could swap
     * places between requests and show up on two pages, or on none.
     *
     * @param bool $fetchJoinCollection true when the query loads several related rows per item (see class comment)
     * @return ListPageViewData<mixed>|null
     */
    public function paginate(
        QueryBuilder $queryBuilder,
        int $page,
        int $perPage,
        bool $fetchJoinCollection = false,
    ): ?ListPageViewData {
        $paginator = new Paginator($queryBuilder, $fetchJoinCollection);

        $pagination = new PaginationViewData($page, $perPage, count($paginator));
        if ($pagination->isOutOfRange()) {
            return null;
        }

        $paginator->getQuery()
            ->setFirstResult($pagination->offset())
            ->setMaxResults($pagination->perPage);

        return new ListPageViewData(iterator_to_array($paginator, false), $pagination);
    }
}
