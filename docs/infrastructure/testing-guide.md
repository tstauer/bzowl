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

Or manually:

```bash
docker compose exec php bash -c './bin/phpunit'
```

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
    yield 'can edit own team' => ['TEAM_EDIT', VoterInterface::ACCESS_GRANTED];
    yield 'cannot delete other team' => ['TEAM_DELETE', VoterInterface::ACCESS_DENIED];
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

### Running E2E Tests

```bash
docker compose exec playwright npx playwright test
```

To run a single test file:

```bash
docker compose exec playwright npx playwright test tests/e2e/theme.spec.ts
```

### Writing E2E Tests

Playwright tests live in `tests/e2e/` and use the `.spec.ts` extension. They run inside
the Playwright Docker container, which connects to the Nginx container over
`bzowl-net`.

### Visual Theme QA

`tests/e2e/tools/theme-shots.mjs` captures a full-page screenshot of a page for every
theme (by toggling `data-theme`, like `theme_controller.js` does). Use it to eyeball
all themes after style changes:

```bash
docker compose exec playwright node tests/e2e/tools/theme-shots.mjs
```

Screenshots land in `var/theme-shots/`. Override the page or output directory with the
`THEME_SHOTS_URL` and `THEME_SHOTS_DIR` environment variables. Keep the theme list in
the script in sync with `src/Enum/ThemeEnum.php`.

## Workflow

1. Write or modify code
2. Run `make run-tests`
3. Fix any failures before committing
4. For frontend changes, verify with Playwright E2E tests as well

Always ensure all tests pass before submitting a pull request.

## See also

- [Fixtures and Factories](fixtures-and-factories.md) -- setting up test data with Foundry
- [Docker and Environment](docker-and-environment.md) -- test environment configuration
