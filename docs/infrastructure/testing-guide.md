# Testing Guide

## PHPUnit

### Configuration

- Config file: `phpunit.dist.xml`
- Bootstrap: `tests/bootstrap.php`
- Source directory: `src/`
- Strict mode: fails on deprecations, notices, and warnings

### Running Tests

From Docker (recommended):

```bash
make run-tests
```

This runs the static analysis first (see [Static Analysis](#static-analysis)), then
PHPUnit, then the E2E tests. A finding stops the run before the test suites start.

PHPUnit alone:

```bash
docker compose exec php bash -c './bin/phpunit'
```

### Test Database

PHPUnit boots the `test` environment, which uses SQLite (`var/data_test.db`, see
`.env.test`). (Re)build it from the entity mapping — the migration chain targets
MySQL (dev/prod) and cannot bootstrap the SQLite test database:

```bash
docker compose exec php bash -c 'rm -f var/data_test.db && ./bin/console doctrine:schema:create --env=test -n && ./bin/console doctrine:fixtures:load -n --env=test'
```

Tests ask no game server: in the `test` environment `tests/Double/SilentBzfutils.php`
answers every server query with no answer (`config/services.yaml`, `when@test`). A test
stores the answer it needs on the `ServerEntity` itself.

### Test Directory Structure

The test directory mirrors `src/`:

| Directory                  | What It Tests                              |
|----------------------------|--------------------------------------------|
| `tests/Security/`         | Voter tests (TeamVoterTest, UserVoterTest, etc.) |
| `tests/Service/`          | Service tests (TeamServiceTest)            |
| `tests/MessageHandler/`   | Invitation handler tests                   |
| `tests/Subscriber/`       | Event subscriber tests                     |
| `tests/EntityListener/`   | Doctrine entity listener tests             |
| `tests/Integration/`      | Integration tests (BzbbAuthenticatorTest)  |
| `tests/Application/`      | Smoke tests (SmokeTest.php)                |

### Canonical Examples

When in doubt about test shape, read one of these first instead of inventing a style:

| Style                                              | Example                                          |
|----------------------------------------------------|--------------------------------------------------|
| Service test with stubbed dependencies + ViewData assertions | [`tests/Service/MessageServiceTest.php`](../../tests/Service/MessageServiceTest.php) |
| Voter test with `DataProvider` for granted/denied  | `tests/Security/TeamVoterTest.php`               |
| Message handler test (async path)                  | files under `tests/MessageHandler/`              |
| Integration test against an external service       | `tests/Integration/BZFlag/Bzbb/BzbbAuthenticatorTest.php` |
| Application smoke test                             | `tests/Application/SmokeTest.php`                |
| Page test: real route + template rendered with synthetic ViewData (`WebTestCase`, DomCrawler assertions) | [`tests/Application/MatchShowPageTest.php`](../../tests/Application/MatchShowPageTest.php) |
| Paginated list page (shared contract via `PaginatedListPageTestTrait`; E2E via `describePaginatedList()` in `tests/e2e/helpers/pagination.ts`) | [`tests/Application/MatchListPageTest.php`](../../tests/Application/MatchListPageTest.php) |
| E2E layout test (bounding boxes, computed styles, desktop vs. 390px) | [`tests/e2e/match_show.spec.ts`](../../tests/e2e/match_show.spec.ts) |

The service-test pattern in `MessageServiceTest` is the project default: build entities by
assigning public properties (`$message->id = 42`), stub repositories and the EM,
and assert against ViewData fields directly.

### Patterns and Conventions

**Data providers** -- use the `DataProvider` attribute for parameterized tests:

```php
use PHPUnit\Framework\Attributes\DataProvider;

#[DataProvider('permissionCases')]
public function testVoterDecision(string $attribute, int $expected): void
{
    // ...
}

public static function permissionCases(): iterable
{
    yield 'can edit own team' => ['TEAM_CAPTAIN_EDIT', VoterInterface::ACCESS_GRANTED];
    yield 'cannot delete other team' => ['TEAM_CAPTAIN_DELETE', VoterInterface::ACCESS_DENIED];
}
```

**Mocking** -- prefer stubs for dependencies:

```php
$repo = $this->createStub(TeamRepository::class);
$repo->method('find')->willReturn($team);
```

**Voter assertions** -- check against the three possible outcomes:

- `VoterInterface::ACCESS_GRANTED`
- `VoterInterface::ACCESS_DENIED`
- `VoterInterface::ACCESS_ABSTAIN`

## Playwright E2E Tests

### Configuration

- Config: `playwright.config.ts`
- Tests: `tests/e2e/`
- Container: `bzowl-playwright`
- Browsers: three Playwright projects.
  - `chromium` runs every spec.
  - `firefox` runs `match_list.spec.ts`, `match_show.spec.ts`, `theme_contrast.spec.ts`,
    `rating_line.spec.ts`, `table_wrapper.spec.ts`, `table_scroll_region.spec.ts`, and
    `min_width.spec.ts`.
    Firefox lays out tables and container queries differently in places: the match list
    showed a scrollbar and an overflowing rating cell only there, and Chromium-only tests
    stayed green.
  - Add a spec to the `firefox` project's `testMatch` when its layout depends on tables,
    container queries, or scroll containers.
  - Headless Firefox in the container finds no pointing device and reports `(hover: none)`,
    so no hover style would apply. The project sets the pointer capabilities of a desktop
    with a mouse (`firefoxUserPrefs` in `playwright.config.ts`).
  - `webkit` runs `table_scroll_region.spec.ts`: Safari does not make scroll boxes
    keyboard-focusable on its own.
  - `unread_count.spec.ts` runs in all three. It notes what every painted frame shows; use
    its `watchFrames()` as the example for "this must not flash".

### Running E2E Tests

```bash
docker compose exec playwright npx playwright test
```

To run a single test file:

```bash
docker compose exec playwright npx playwright test tests/e2e/theme.spec.ts
```

To run one browser only:

```bash
docker compose exec playwright npx playwright test --project=firefox
```

### Writing E2E Tests

Playwright tests live in `tests/e2e/` and use the `.spec.ts` extension. They run inside
the Playwright Docker container, which connects to the Nginx container over
`bzowl-net`.

`tests/e2e/min_width.spec.ts` checks every page at the smallest width the site promises
(20rem, see [design/daylight.md](../design/daylight.md)): 320 px at the default text size
and 640 px at 200 % text. A new page goes into its `PAGES` list.

### Logging In for E2E Tests

The BZBB flow cannot be automated (external redirect, real credentials), so
specs log in through the test-only route
`/login/test/{username}` (`src/Security/TestLoginAuthenticator.php`, see
[architecture/security-model.md](../architecture/security-model.md)). Use the
shared helper:

```ts
import { loginAs } from './helpers/auth';

await loginAs(page, 'player1'); // asserts the account menu's "Signed in as" as proof of success
```

Available personas come from `src/Story/DefaultUsersStory.php`:

| Persona       | Grants                                                      | Use for |
|---------------|-------------------------------------------------------------|---------|
| `admin1`      | `ROLE_ADMIN` (voters grant admins everything)               | admin-only GUI |
| `referee1`    | match create/edit/delete, server view, messaging            | match forms |
| `player1`     | verified player set: messaging, invitations, team read      | read-heavy specs (never mutated) |
| `player2`     | same as `player1`                                           | message and invitation recipient |
| `teamleader1` | team create/edit/delete (mutation-dedicated)                | team-create spec |
| `inbox1`      | receives messages only (count-dedicated)                    | header-inbox spec: exact unread counts |
| `reader1`     | reads messages only; a fixed inbox with one read and one unread message | looking at the message list and a message: the "New" tag, the message view |
| `captain1`    | read-only player who owns "Captain Team"                    | home page "Your team" |
| `viewer1`     | read-only player who owns "Active Team1": 8 official matches (dips below the start rating, one draw) and a fun match, dated so the team is active when the fixtures are loaded | looking at "Your team" and the team page by eye: record, pie, rating line with its low, "Not counted" |
| `viewer2`     | read-only player who owns "Active Team2": one rated match   | the rating line's one-match state (the sentence alone) |

**Rules of thumb:**

- Specs that *mutate* shared dev-DB state get a dedicated persona — the suite
  runs parallel workers against one persistent database, and while
  `teamleader1` briefly owns a team, no other spec may read team or message
  pages through the same user (403s and stale lazy team references otherwise).
- Read-only specs share `player1`/`player2`.
- A spec that compares exact counts across loads needs a persona of its own
  as well, since other specs read `player1`'s messages in parallel:
  `inbox1` gets its messages from `tests/e2e/header_inbox.spec.ts` alone
  (sent by `player2`), and no other spec may log in as it.
- A spec that needs a message to look at uses `reader1`, whose two messages come
  with the fixtures. It opens the read one ("Welcome to the league") only: opening
  a message marks it read, and the unread one must stay unread for the next run.
  No spec writes to `reader1`.
- A spec never relies on what another spec left behind, or on what the random part
  of the fixtures happened to give: names, dates, and counts differ with every load.
  It uses data the fixtures pin (a persona, a team with a fixed name), or it writes
  what it needs into the page itself.
- In `tests/e2e/team_create.spec.ts`, `teamleader1` invites `player2` from a
  team it deletes again. The stack's `worker` service makes the invitation,
  and the test waits for it; deleting the team removes the invitation, while
  the website's message to `player2` stays.
- `viewer1` and `viewer2` are for people and mockup scripts looking at the
  pages (`/login/test/viewer1`); no spec may change their data. Both see
  times in Europe/Berlin, while the other personas get a random zone on each load. Their teams
  are pinned by `tests/Application/VisualCheckTeamsTest.php`.

### Text Contrast (Readability)

`tests/e2e/theme_contrast.spec.ts` runs axe-core's WCAG color-contrast rule on
seven representative surfaces (home, user table, team form, messages, match
detail, match list, seasons) in every theme, in Chromium and Firefox, logging in
as a persona where needed. For the match list it also checks the tinted states:
the team row under the pointer and the match that holds the keyboard focus. The match id depends on fixture data, so each test
discovers it by following the first match link (the linked date) from the match
list. A theme whose text drops below AA fails the
suite instead of waiting for someone to eyeball it. The Symfony debug toolbar
is excluded — upstream tooling, not app UI.

**Known gap:** axe cannot compute contrast against image or gradient bands
(themes with `--background-image`, e.g. 6x7, 42, simple-orange, fabulous,
snow, blossom) — such elements are reported "incomplete", not as violations.
Band-level text (folder tabs, page eyebrows, notes) therefore relies on the
visual theme-shot pass; component styles use the band ink
(`--color-on-background`) and the per-theme `--*-color` overrides instead of
hoping the scan catches regressions.

### Visual Theme QA

`tests/e2e/tools/theme-shots.mjs` captures a full-page screenshot of a page for every
theme (via the `theme` cookie, the same one `theme_controller.js` writes). Use it to
eyeball all themes after style changes:

```bash
docker compose exec playwright node tests/e2e/tools/theme-shots.mjs
```

The app is mobile-first, so every run captures two viewport tiers, each into its
own directory below the output dir with one composite per theme: `desktop/`
(the `xl` step from `assets/styles/utilities/_breakpoints.scss`) and `mobile/`
(an emulated iPhone 14 — `isMobile`/`hasTouch`, so hover-gated styles stay off
and the burger nav shows). The tool fails loudly when a tier width would leave
its breakpoint range (mobile < `md`, desktop ≥ `md` — iPad portrait counts as
desktop), warning instead if it can no longer read the steps from the
breakpoints file.

By default it captures the public pages, the match detail page, and
permission-gated pages, logging in as a fixture persona for the latter:
`/news`, `/teams`, `/matches`, `/matches/*/show`, `/users`,
`player1@/messages`, `player1@/teams/create`, `referee1@/matches/create`,
`admin1@/servers`. Override the list with `THEME_SHOTS_PATHS`
(`persona@/path` entries log in as that persona; entries without `@` stay
anonymous), a single URL with `THEME_SHOTS_URL`, the output directory with
`THEME_SHOTS_DIR` (default `var/theme-shots/`), the tiers with
`THEME_SHOTS_VIEWPORTS` (default `desktop,mobile`), and the desktop viewport
with `THEME_SHOTS_WIDTH`/`THEME_SHOTS_HEIGHT`. Pass overrides into the
container with `docker compose exec -e NAME=value playwright …`. Persona
pages fail loudly on the console when the test login is unavailable. A `*`
segment is a wildcard: detail-page ids change with every fixture load, so the
tool resolves them by following the first matching link from the page before
the `*` (`/matches/*/show` → first `View` link on `/matches`). Keep the theme
list in the script in sync with `src/Enum/ThemeEnum.php`.

## Static Analysis

PHPStan reads `src/` and `tests/` without running them and reports code that cannot
work: a method that does not exist, a value of the wrong type, a check that is always
true. It knows the service container, the entity mapping, and PHPUnit's assertions
through its Symfony, Doctrine, and PHPUnit extensions.

```bash
make phpstan
```

- Config file: `phpstan.dist.neon` (level 5). A local `phpstan.neon` overrides it and
  is not committed.
- The target warms the dev cache first. The analysis reads the service container the
  dev kernel writes to `var/cache/dev/`, so a stale cache gives stale findings.
- A run takes about a minute after a larger change and a few seconds after that: the
  result cache is kept in `var/cache/phpstan/`.

**Working with findings**

- Fix the code. There is no baseline, and tests are checked at the same level as `src/`.
- While a test is red because the method it calls does not exist yet, the analysis
  reports that call. It clears with the implementation.
- The configuration ignores one kind of finding in four enum tests and says why there.
  Ask the user before adding another entry or an inline ignore.
- An ignore entry that matches nothing is reported on a full run, so the list cannot
  go stale. A run on a single file does not report it.

**A flag that a stub switches**

A test that keeps a flag, switches it inside one stubbed call, and asserts on it inside
another needs the flag's type stated. The analysis takes the type from the first value
and calls the assertion always false. See `tests/Service/TeamServiceTest.php`:

```php
/** @var bool $inTransaction The stubbed transaction below switches it. */
$inTransaction = false;
```

## Workflow

1. Write or modify code
2. Run `make run-tests`
3. Fix any failures before committing
4. For frontend changes, verify with Playwright E2E tests as well

Always ensure all tests pass before submitting a pull request.

## See also

- [Fixtures and Factories](fixtures-and-factories.md) -- setting up test data with Foundry
- [Docker and Environment](docker-and-environment.md) -- test environment configuration
