# Static Pages Domain

## Overview

The league writes some texts itself: the welcome text on the home page, "Rules", "FAQ", and
the pages that came over from the old website. Admins edit them in the app, in Markdown, near
where they read them: "Edit" on the page, "Edit welcome text" on the home page, and an
overview at `/pages` ("Pages" in the account menu). There they also add, rename, and delete
pages. There is no admin area.

## Key entities

### StaticPagesEntity (`src/Entity/StaticPagesEntity.php`, table: `bzowl_static_pages`)

Uses private properties with getters/setters (legacy entity style, unlike the public-property
pattern used elsewhere in the codebase).

| Field        | Type / Mapping                          | Notes                                    |
|--------------|-----------------------------------------|------------------------------------------|
| id           | int, auto-generated (private)           | Primary key                              |
| author       | int (private)                           | Author user ID (not a relation); on a text of the old website an ID of that website |
| page         | string(1000) (private)                  | Address of the page (`/Rules/`), `/` for the welcome text |
| content      | text (private)                          | The clean HTML visitors see; empty means "no text" |
| rawContent   | text (private)                          | The Markdown an admin wrote; BBCode in a text of the old website, never read |
| lastModified | DateTimeImmutable (private)             | Last edit timestamp, default CURRENT_TIMESTAMP |

Indexed on `page` column (`idx_page`).

### StaticPageVersionEntity (`src/Entity/StaticPageVersionEntity.php`, table: `bzowl_static_page_version`)

Every save adds a version. Visitors' pages do not read this table.

| Field       | Type / Mapping                        | Notes                                       |
|-------------|---------------------------------------|---------------------------------------------|
| id          | int, auto-generated                   | Primary key                                 |
| page        | string(256)                           | Address, as in `bzowl_static_pages`         |
| number      | int                                   | 1, 2, 3 … per page                          |
| rawContent  | text                                  | Markdown; empty for a text of the old website |
| content     | text                                  | Clean HTML; for a text of the old website as it was |
| author      | ManyToOne UserEntity, nullable        | Nobody for a text of the old website, or after the account is gone |
| createdAt   | DateTimeImmutable                     |                                             |

The unique index `uniq_static_page_version` (`page`, `number`) decides when two admins save at
the same moment.

### PathEntity (`src/Entity/PathEntity.php`, table: `bzowl_cms_paths`)

Maps incoming request paths to CMS addon handlers.

| Field       | Type / Mapping              | Notes                                      |
|-------------|-----------------------------|--------------------------------------------|
| id          | int, auto-generated         | Primary key                                |
| requestPath | string(256), default '/'    | The URL path to match                      |
| title       | string(256), default 'Untitled' | Page title for display                 |
| addon       | string(256), default 'staticPageEditor' | Handler identifier              |

Indexed on `request_path` column (`idx_request_path`).

Supported addon values and their handlers (as wired in `DynamicPageController::handleLegacyAddon()`):
- `staticPageEditor` -- the title as `<h1>` and the text from `StaticPagesService` on a card (`pages/static.html.twig`)
- `newsSystem` -- forwards to `App\Controller\NewsController::index`, which renders the news list (see [news.md](news.md))
- `pmSystem` -- renders PM index template
- `onlineUserSystem` -- renders online users template
- `logoutSystem` -- redirects to the logout address with its token; from another site it logs nobody out
- Others -- renders a "not yet migrated" fallback

## Business rules

- **Who:** only holders of `EDIT_STATIC_PAGES` (admins) edit, add, rename, and delete. Everybody reads.
- **Which pages:** the rows of `bzowl_cms_paths` with the add-on `staticPageEditor`, and always
  "Rules" (`/Rules/`) and "FAQ" (`/FAQ/`), also without a row (`src/Enum/FixedPageEnum.php`).
- **Addresses** have a slash at each end and are found whatever their case. A new one has
  letters from A to Z, digits, and hyphens, 100 characters at most. It must not be another
  page's, nor hide a part of the website: the form asks the router, and
  `StaticPageAddressChecker` lists the few addresses the router does not know. An address of the
  old website may have other characters and stays valid while it is unchanged.
- **Renaming** changes the name, the address, or both. The text and its versions move along, in
  one transaction. The old address answers "not found"; the form says so before.
- **"Rules" and "FAQ"** can get another name (which adds their row to `bzowl_cms_paths`), but
  keep their address and cannot be deleted. The home page has "Edit" only.
- **Deleting** is final: the page, its text, and all its versions. The page that asks names the
  way that keeps them, an empty text.
- **An empty text:** the home page shows its standard sentence (`home.intro.text`); another
  page says "Nothing on this page yet." and leaves the visitors' footer.
- **Footer:** every page links the pages with a text, "Rules" and "FAQ" first. Admins also see
  the empty ones, marked "empty". The error page leaves the links out, so it needs no database.
- **Markdown** becomes HTML with `App\Service\MarkdownParser` (`Parsedown`) and is cleaned like a news entry
  (`app.news_content`). Pictures are removed; the preview names them. Nothing left to read is
  saved as empty.
- **Two admins at once:** the form carries the number of the version it was opened with. When a
  newer one is there, nothing is saved. The page (409) keeps the typed text, shows the other
  text with the lines that are new and gone, and a second press replaces it on purpose. There is
  no lock: a phone put away would keep the page locked.
- **Unchanged text:** saving it writes nothing.
- **Older versions** are listed under the edit form, without empty ones and the text visitors
  see now. Each opens in the same form (`?version=3`) in a new tab, with the current text and
  the lines that differ beside it. Saving brings it back as a new version, so nothing is lost.
  A version of the old website has no Markdown: it can only be read and copied from.
- **Known and accepted:** an edit form that is open while the page is renamed or deleted answers
  "not found" when it is saved. Two admins who add the same address at the same moment make two
  rows; the first one counts, and deleting the page removes both. A save at the same moment as a
  delete can leave a text without a page; "Add page" with that address brings it to light.

## Texts of the old website

A text is "old" when its `content` is not empty and is not the `content` of the page's latest
version. That is a text from the migration, or one somebody changed in the database. It cannot
be turned into Markdown, so:

- visitors see it as it is, cleaned;
- at the first edit the field is empty and the old text stands beside it. An empty save is
  refused, else one press would delete the rules;
- the first save keeps the old text as a version, with its date and without an author.

`app:import:bz-owl` (`src/Service/Import/BzOwlWebsite.php`) takes over the pages an admin wrote
(add-on `staticPageEditor`):

- The old tables store `Rules/`; the command puts the slash in front, so the page opens at its
  old address `/Rules/`.
- Rows of other add-ons (`Teams/`, `PM/`, `Config/`) do not come over. They named parts of the
  old website, and would be empty pages here.
- The row `/` does not come over either, so the new home page stays. Its text does, to
  `bzowl_static_pages` with the page `/`: the home page shows it in place of the standard sentence.

Import the old website **before** anybody edits a page here: the command adds rows and does not
look for a text that is there already.

Edit texts in the app, not in the database: a change there makes the text an "old" one, which
has to be written anew.

`src/Controller/OldAddressController.php` leads old addresses to the new ones with a permanent
redirect: `/Teams/` to `/teams`, `/Matches/` to `/matches`, `/News/` to `/news`, `/PM/` to
`/messages`, `/Online/` and `/Players/` to `/users`, and `/Pages/` to `/pages`. An import keeps the
numbers of players, teams, and matches, so old links with a number lead to the page itself:
`/Players/?profile=12`, `/Teams/?profile=12`, `/players/12/...`, `/teams/12/...`, `/matches/12`.
Links with a name instead of the number do not. `/Bans/` leads to `/bans`
(`BanController`). `/Config/` and `/Logout/` answer "not found".

## Service layer

### StaticPagesService (`src/Service/StaticPagesService.php`)

- `find()` -- a page by its address, or null
- `findForEdit()` -- the Markdown to edit, the old text if there is one, and the latest version's number
- `save()` -- writes the text and its version in one transaction; throws `StaticPageChangedException`
  when another admin saved first
- `conflict()` -- what the other admin saved, for that page
- `add()`, `rename()`, `delete()` -- a page with its text and versions
- `olderVersions()`, `findVersion()` -- what an admin can read again or bring back
- `links()` -- the footer's links in one query, without the texts (Twig: `static_page_links()`)
- `list()` -- the rows of the overview

### StaticPageAddressChecker (`src/Service/StaticPageAddressChecker.php`)

`isTaken()` -- whether a page may have an address (see "Addresses" above).

### StaticPageRenderer (`src/Service/StaticPageRenderer.php`)

Markdown to clean HTML, for saving and for the preview, and the cleaning of old HTML.
`src/Service/DroppedPictureFinder.php` names the pictures it removes, here and for team
descriptions.

## Controller routes

### StaticPageController (`src/Controller/StaticPageController.php`)

All need `EDIT_STATIC_PAGES`. Visitors go to the login, other players get 403.

| Route name              | Method    | Path                    | Notes                                    |
|-------------------------|-----------|-------------------------|------------------------------------------|
| app_static_page_list    | GET       | /pages                  | Overview: page, last change, by whom     |
| app_static_page_add     | GET, POST | /pages/add              | Name and address, then on to the edit form |
| app_static_page_rename  | GET, POST | /pages/rename/{address} | Not found for the home page              |
| app_static_page_delete  | GET, POST | /pages/delete/{address} | Asks first; not found for the home page, "Rules", and "FAQ" |
| app_static_page_edit    | GET, POST | /pages/edit/{address}   | `/pages/edit/Rules/`; without an address the welcome text; `?version=3` for an older version |
| app_static_page_preview | POST      | /pages/preview          | The preview's HTML; saves nothing        |

### DynamicPageController (`src/Controller/DynamicPageController.php`)

| Route name        | Method | Path        | Notes                                        |
|-------------------|--------|-------------|----------------------------------------------|
| app_home          | GET    | /           | Home page; checks CMS path, falls back to template |
| app_dynamic_page  | GET    | /{path}     | Catch-all (priority -2, after the old links to players, teams, and matches), path requirement `.+` |

The controller delegates to `handleLegacyAddon()` which uses a `match` expression to route
each addon type to the appropriate template or controller forward.

## Related files

- `src/Entity/StaticPagesEntity.php`, `src/Entity/StaticPageVersionEntity.php`, `src/Entity/PathEntity.php`
- `src/Repository/StaticPagesRepository.php`, `src/Repository/StaticPageVersionRepository.php`, `src/Repository/PathRepository.php`
- `src/Service/StaticPagesService.php`, `src/Service/StaticPageAddressChecker.php`, `src/Service/StaticPageRenderer.php`
- `src/Controller/StaticPageController.php`, `src/Controller/DynamicPageController.php`, `src/Controller/OldAddressController.php`
- `src/Form/Type/StaticPageEditType.php`, `src/Form/Type/StaticPageNameType.php`
- `src/Service/Import/BzOwlWebsite.php`, `src/Service/Import/PageAddresses.php`
- `src/Enum/PermissionEnum.php` (EDIT_STATIC_PAGES)
- `assets/controllers/description_preview_controller.js` (the preview, shared with the team's edit page)
- `config/packages/framework.yaml` (`app.news_content`)

## See also

- [docs/domain/news.md](news.md) -- the same Markdown and cleaning
- [docs/design/daylight.md](../design/daylight.md) -- how the pages look
- [docs/architecture/](../architecture/) -- route priority and catch-all pattern
- [docs/infrastructure/](../infrastructure/) -- legacy migration patterns
