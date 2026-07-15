# Static Pages Domain

## Overview

The static pages system is a lightweight CMS inherited from the legacy BZFlag community site.
It maps URL paths to content pages stored in the database, supporting both rendered HTML and
raw BBCode source. A path routing entity connects request URLs to addon handlers.

## Key entities

### StaticPagesEntity (`src/Entity/StaticPagesEntity.php`, table: `bzowl_static_pages`)

Uses private properties with getters/setters (legacy entity style, unlike the public-property
pattern used elsewhere in the codebase).

| Field        | Type / Mapping                          | Notes                                    |
|--------------|-----------------------------------------|------------------------------------------|
| id           | int, auto-generated (private)           | Primary key                              |
| author       | int (private)                           | Author user ID (not a relation)          |
| page         | string(1000) (private)                  | Path string identifying the page         |
| content      | text (private)                          | Rendered HTML                            |
| rawContent   | text (private)                          | Source in BBCode                         |
| lastModified | DateTimeImmutable (private)             | Last edit timestamp, default CURRENT_TIMESTAMP |

Indexed on `page` column (`idx_page`).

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
- `staticPageEditor` -- renders via `StaticPagesService`
- `newsSystem` -- **broken legacy holdover.** The controller forwards to `App\Controller\NewsController::index`, but `NewsController` does **not** exist in the current codebase. Any request that hits a `newsSystem` path will fail at runtime. The news system has not yet been ported from bz-owl 1.x.
- `pmSystem` -- renders PM index template
- `onlineUserSystem` -- renders online users template
- `logoutSystem` -- redirects to logout route
- Others -- renders a "not yet migrated" fallback

## Business rules

- The `author` field stores a user ID as an integer, not a Doctrine relation (legacy design).
- Content is stored in dual format: `rawContent` (BBCode source) and `content` (rendered HTML).
- Path matching adds a trailing slash for consistency with the legacy system.
- The dynamic page route has `priority: -1` so it acts as a catch-all after all other routes.
- Only users with the `EDIT_STATIC_PAGES` permission can manage pages (admin-only).
- The home page (`/`) checks for a CMS path entry before falling back to the default template.

## Service layer

### StaticPagesService (`src/Service/StaticPagesService.php`)

- `getContent(string $path)` -- retrieves rendered HTML content for a given page path

Markdown/BBCode rendering is handled via `Parsedown`, registered in `config/services.yaml`.

## Controller routes

### DynamicPageController (`src/Controller/DynamicPageController.php`)

| Route name        | Method | Path        | Notes                                        |
|-------------------|--------|-------------|----------------------------------------------|
| app_home          | GET    | /           | Home page; checks CMS path, falls back to template |
| app_dynamic_page  | GET    | /{path}     | Catch-all (priority -1), path requirement `.+` |

The controller delegates to `handleLegacyAddon()` which uses a `match` expression to route
each addon type to the appropriate template or controller forward.

There is no dedicated CRUD controller for editing static pages in the current codebase; page
management is done through the `EDIT_STATIC_PAGES` permission (admin-only).

## Voter rules

Static pages use a simple permission check rather than a dedicated voter:

- **EDIT_STATIC_PAGES** (`allow_edit_static_pages`): required to create or edit pages. This is
  an admin-level permission defined in `PermissionEnum`.
- The dynamic page controller itself has no `#[IsGranted]` attributes; pages are publicly viewable.
- Read access to rendered pages is unrestricted (no authentication required).

## Related files

- `src/Entity/StaticPagesEntity.php`
- `src/Entity/PathEntity.php`
- `src/Service/StaticPagesService.php`
- `src/Controller/DynamicPageController.php`
- `src/Enum/PermissionEnum.php` (EDIT_STATIC_PAGES)
- `src/Repository/StaticPagesRepository.php`
- `src/Repository/PathRepository.php`
- `config/services.yaml` (Parsedown registration)

## See also

- [docs/domain/users.md](users.md) -- author field references user IDs
- [docs/architecture/](../architecture/) -- route priority and catch-all pattern
- [docs/infrastructure/](../infrastructure/) -- legacy migration patterns
