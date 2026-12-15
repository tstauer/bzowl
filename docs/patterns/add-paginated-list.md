# Add a Paginated List

## When to use

Any list that can grow without bound (players, matches, news, …). Never load a
whole table for a list page, and never hand-roll `setFirstResult()` /
`setMaxResults()` for it: one shared paginator counts the items, checks the page
number, and loads the page; one Twig component renders the page navigation.

Existing lists: `/users` (`UserService::getListPage()`), `/matches`
(`MatchService::getListPage()`), `/news` (`NewsController::index()`).

## Building blocks

| Piece | Role |
|-------|------|
| `src/Service/ListPaginator.php` | `paginate(QueryBuilder, page, perPage, fetchJoinCollection)` → `ListPageViewData` or null for a page outside the list |
| `src/Dto/ListPageViewData.php` | The page's `items` plus its `pagination`; `map()` converts entities into view data |
| `src/Dto/PaginationViewData.php` | Page arithmetic (page count, from/to, previous/next, page links with gaps) |
| `templates/components/pagination.html.twig` | The page navigation; renders nothing for a single page |
| `tests/Application/PaginatedListPageTestTrait.php` | Shared PHPUnit contract: first/second/last page, pager state, 404s |
| `tests/e2e/helpers/pagination.ts` | Shared Playwright contract: `describePaginatedList()` |

## Step-by-step

### 1. Repository: expose the ordered list query

Return a `QueryBuilder`, not results. Fetch-join what the page renders (avoid
n+1 queries) and give the order a unique tie-breaker, or page boundaries shift:

```php
public function createListQueryBuilder(): QueryBuilder
{
    return $this->createQueryBuilder('x')
        ->leftJoin('x.owner', 'o')
        ->addSelect('o')
        ->orderBy('x.createdAt', 'DESC')
        ->addOrderBy('x.id', 'DESC');
}
```

### 2. Service: paginate and map

```php
/** Items per page on the xxx list. */
public const int LIST_PAGE_SIZE = 50;

/** @return ListPageViewData<XxxViewData>|null */
public function getListPage(int $page): ?ListPageViewData
{
    return $this->listPaginator
        ->paginate($this->repository->createListQueryBuilder(), $page, self::LIST_PAGE_SIZE)
        ?->map(fn(XxxEntity $xxx) => $this->getViewData($xxx));
}
```

Pass `fetchJoinCollection: true` when the query fetch-joins a **to-many**
association (e.g. a match's results). Without it the SQL `LIMIT` counts joined
rows, not items, and pages come up short.

### 3. Controller: page parameter and 404

```php
#[Route('/xxx', name: 'app_xxx_list')]
public function list(#[MapQueryParameter] int $page = 1): Response
{
    $list = $this->xxxService->getListPage($page);
    if ($list === null) {
        throw $this->createNotFoundException(sprintf('Xxx list page %d does not exist.', $page));
    }

    return $this->render('pages/xxx/list.html.twig', [
        'items' => $list->items,
        'pagination' => $list->pagination,
    ]);
}
```

A non-numeric `?page=abc` already answers 404 through `MapQueryParameter`.

### 4. Template: include the page navigation below the list

```twig
{{ include('components/pagination.html.twig', {pagination: pagination, route: 'app_xxx_list', label: 'xxx.label.pages'|trans, items: 'xxx.title.list'|trans}) }}
```

Add the `xxx.label.pages` translation (the navigation's accessible name, e.g.
"Match pages"). `items` names what the list counts for the line beside the links,
"Matches 201 to 250 of 517" (in words: a screen reader reads "1–20" as one number).
Phones see the first, the current and the last page with arrows; wider screens the
neighbours too (`PaginationViewData::pages()` with 0 and 1 around the current page,
design/daylight README "Page links").

### 5. Tests

- PHPUnit: a `WebTestCase` that `use`s `PaginatedListPageTestTrait` and
  implements its six hooks (`listPath`, `pagerLabel`, `itemsName`, `perPage`,
  `itemSelector`, `expectedTotal`). Add list-specific checks (order, extra
  blocks) next to it — see `tests/Application/MatchListPageTest.php`.
- E2E: call `describePaginatedList({...})` from `tests/e2e/helpers/pagination.ts`
  — see `tests/e2e/news_list.spec.ts`. It needs fixtures for at least three pages.
- Seed enough fixture data in `src/Story/DemoDataStory.php` so the pager is
  always exercised.

## Checklist

- [ ] The list query has a unique tie-breaker in its order
- [ ] `fetchJoinCollection: true` if (and only if) a to-many association is fetch-joined
- [ ] Out-of-range pages answer 404
- [ ] New `*.label.pages` translation key
- [ ] Page test uses `PaginatedListPageTestTrait`, E2E uses `describePaginatedList()`
- [ ] Fixtures fill at least three pages
