# News System

Ported from the legacy bz-owl `newsSystem` addon as native Symfony CRUD,
following the established project patterns in [../patterns/](../patterns/).

Navigation: the main nav in `templates/base.html.twig` includes a public "News" tab linking to `app_news_list`.

## Entity

`src/Entity/NewsEntity.php` (table `bzowl_news`, migration `Version20260716162115`):

| Field            | Column            | Notes                                                    |
|------------------|-------------------|----------------------------------------------------------|
| `id`             | `id`              | Auto increment PK                                        |
| `title`          | `title`           | string(256), default `'News'`                            |
| `author`         | `author_id`       | Nullable `ManyToOne` to `UserEntity`, `ON DELETE SET NULL` |
| `authorOverride` | `author_override` | Nullable string; display name shown instead of the author ("Author" in the form) |
| `content`        | `content`         | Rendered, sanitized HTML (never edited directly)         |
| `rawContent`     | `raw_content`     | Markdown source                                          |
| `page`           | `page`            | string(100), default `'news'` (legacy multi-page support), indexed |
| `createdAt`      | `created_at`      | `DateTimeImmutable`                                      |
| `submissionKey`  | `submission_key`  | Nullable string(32); hash of the new-entry form's one-time key and what was sent, unique with `author_id` (`uniq_news_submission`, migration `Version20261031081529`) |

`NewsEntity::getAuthorName()` returns `authorOverride` when set, else the author's username.

## Rendering

`src/EntityListener/NewsEntityListener.php` converts `rawContent` (Markdown, via
`App\Service\MarkdownParser`, a `Parsedown` whose aligned table columns outlast the sanitizer:
`tests/Service/MarkdownTableAlignmentTest.php`) to sanitized HTML (`app.news_content` sanitizer in
`config/packages/framework.yaml`) on `prePersist`/`preUpdate` — same pattern as
`TeamEntityListener`.

## Routes and permissions

`src/Controller/NewsController.php`:

| Route                | Name              | Permission (`PermissionEnum`)          |
|----------------------|-------------------|----------------------------------------|
| `GET /news?page={n}` | `app_news_list`   | public                                 |
| `GET /news/{id}`     | `app_news_show`   | public (`{id}` constrained to `\d+`)   |
| `/news/add`          | `app_news_add`    | `NEWS_ADD` (`allow_add_news`)          |
| `/news/{id}/edit`    | `app_news_edit`   | `NEWS_EDIT` (`allow_edit_news`)        |
| `/news/{id}/delete`  | `app_news_delete` | `NEWS_DELETE` (`allow_delete_news`)    |

The list shows entries in full, newest first, `NewsController::LIST_PAGE_SIZE` (10)
per page through the shared `ListPaginator` over
`NewsRepository::createLatestListQueryBuilder()` (see
[patterns/add-paginated-list.md](../patterns/add-paginated-list.md)); pages outside
the list answer 404. Pagination links always point at `/news`, also when the list is
reached through the legacy `newsSystem` CMS path.

The show page is the entry's permalink: list titles link to it, it carries a
self-referencing `<link rel="canonical">` (via the `meta` block in `base.html.twig`),
and it hosts the management actions — edit/delete buttons appear only there, not on
the full-text list.

The new-entry form carries a one-time key (`SubmissionKeyType`, option
`with_submission_key` on `NewsEditType`; the edit form has none), stored together with
what was sent. The same form sent twice (a double click, a retry after a lost answer)
adds the entry once and leads to the list both times; changed after sending, it adds the
changed entry. The key is unique per `author`, the logged-in user; `authorOverride` is
only the name shown.

`NEWS_SET_AUTHOR` (`allow_set_different_news_author`) exposes the `authorOverride`
field in `NewsEditType` (option `allow_author_override`). Permission names match the
legacy bz-owl session flags, so BZBB-provided permissions work verbatim; checks go
through the generic `PermissionVoter`.

The legacy `newsSystem` CMS addon path forwards to `NewsController::index`
(see [static-pages.md](static-pages.md)).

## Forms and templates

- `src/Form/Type/NewsEditType.php` (title, rawContent, optional authorOverride)
- `src/Form/Type/NewsDeleteType.php` (confirmation only)
- `templates/pages/news/{list,show,add,edit,delete}.html.twig`

## Legacy data import

[operations/import.md](../operations/import.md) describes the two commands. Entries of a bz-owl
database (`src/Service/Import/BzOwlWebsite.php`) have two peculiarities:

- The author is only a name there. It becomes the account with that name, else `authorOverride`.
- The HTML the old website made of its marks (`[b]`) becomes `rawContent`: it is Markdown, too, so
  the entry looks as before and stays so after an edit.

The legacy `page` column holds the path of the page an entry was written on, as typed in
the address. `Bans/` (in any case) becomes `Bans/`: these entries are in the list of bans only
(see [users.md](users.md)). Every other entry becomes `news`, the name `/news` and the home page
ask for.

## Tests and fixtures

- `tests/EntityListener/NewsEntityListenerTest.php`
- `tests/Command/ImportBzOwlCommandTest.php` (which list a legacy entry is in)
- `tests/Application/NewsAddPageTest.php` (the same form sent twice)
- `/news` covered by `tests/Application/SmokeTest.php`, `tests/Application/NewsPageTest.php`
- Pagination: `tests/Application/NewsListPageTest.php`, `tests/e2e/news_list.spec.ts`
- `src/Factory/NewsEntityFactory.php` (Foundry)
- `src/Story/DemoDataStory.php` seeds demo news entries (`NEWS_COUNT` = 30 weekly entries by random authors — several list pages — plus curated entries by the test users, one with an author override)
