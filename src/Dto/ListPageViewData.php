<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * One page of a paginated list: the page's items plus the page arithmetic the
 * pager needs (templates/components/pagination.html.twig). Produced by
 * App\Service\ListPaginator.
 *
 * @template T
 */
final readonly class ListPageViewData
{
    /**
     * @param list<T> $items in list order
     */
    public function __construct(
        public array $items,
        public PaginationViewData $pagination,
    ) {
    }

    /**
     * The same page with every item converted, typically entity → view data.
     *
     * @template U
     * @param callable(T): U $mapper
     * @return self<U>
     */
    public function map(callable $mapper): self
    {
        return new self(array_map($mapper, $this->items), $this->pagination);
    }
}
