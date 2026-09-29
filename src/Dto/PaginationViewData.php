<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Page arithmetic for paginated lists (1-based pages). Holds only the three
 * inputs; everything a template needs is derived, so it can never disagree
 * with itself. Rendered by templates/components/pagination.html.twig.
 */
final readonly class PaginationViewData
{
    public function __construct(
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }

    public function pageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    /**
     * True when the page number is below 1 or above the last page. An empty
     * list still counts as having page 1 (shown with no items).
     */
    public function isOutOfRange(): bool
    {
        return $this->page < 1 || $this->page > $this->pageCount();
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** 1-based position of the first item on this page (0 for an empty list). */
    public function from(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount();
    }

    /**
     * Page numbers to link: first, last, and the current page with its
     * neighbours; null marks a gap ("…"). A gap of a single page shows that
     * page instead — "…" would take the same room. Keeps the control short
     * on phones.
     *
     * @return list<int|null>
     */
    public function pages(int $around = 1): array
    {
        $last = $this->pageCount();
        $shown = array_unique([1, $last, ...range(max(1, $this->page - $around), min($last, $this->page + $around))]);
        sort($shown);

        $pages = [];
        $previous = 0;
        foreach ($shown as $number) {
            if ($number - $previous === 2) {
                $pages[] = $previous + 1;
            } elseif ($number - $previous > 2) {
                $pages[] = null;
            }
            $pages[] = $number;
            $previous = $number;
        }

        return $pages;
    }
}
