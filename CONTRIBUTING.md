# Contributing to BZOWL

Welcome! This guide is aimed at a **developer already familiar with Symfony**
who wants to get productive on BZOWL in an afternoon. If you're brand new to
the project, start at [`README.md`](README.md) for the elevator pitch and a
30-second quickstart, then come back here.

> BZOWL is currently a **solo project**. Outside contributions are welcome
> but expect informal review and a small bus factor.

## What you should already know

You'll be most effective if you're comfortable with:

- Symfony 8.x (controllers, forms, voters, messenger, events)
- Doctrine ORM 3 (attribute mapping, repositories, migrations)
- Twig and Stimulus (server-rendered HTML enhanced with small JS controllers)
- PHPUnit (the project uses 12+, with data providers and stubs)

You don't need to know BZFlag itself. Domain terms (BZBB, BZFS, ELO, callsign,
…) are explained in [`docs/GLOSSARY.md`](docs/GLOSSARY.md).

## Get the project running

Prerequisites: Docker + Docker Compose.

```bash
git clone <repo-url> bzowl
cd bzowl
make build           # build the PHP image (once)
make up              # start mysql, php, nginx, mailpit, playwright
make install         # composer install inside the PHP container
make migrate         # run Doctrine migrations
make fixtures-load   # seed demo users and data
```

Open <http://localhost>. Fixture login credentials are listed in the
[README](README.md#quickstart-local-development). Mailpit (dev mail catcher)
runs at <http://localhost:8025>.

Useful targets while developing:

| Command              | What it does                                             |
|----------------------|----------------------------------------------------------|
| `make php-shell`     | open a bash shell inside the PHP container               |
| `make migrate`       | run pending Doctrine migrations                          |
| `make fixtures-load` | reload demo fixtures (purges + reloads — dev only)       |
| `make db-reset`      | drop the DB and rebuild it from migrations + fixtures (dev only — destroys all data) |
| `make run-tests`     | run PHPUnit + Playwright                                 |
| `make down`          | stop the containers                                      |
| `make help`          | full target list                                         |

### Authenticating against BZBB

For day-to-day development you log in via the fixture users (local password
checks). To exercise the **real** BZBB-delegated authentication flow you need
a [BZBB forum](https://forums.bzflag.org/) account — the project redirects to
`my.bzflag.org/weblogin.php` and validates the returned token against the BZBB
DB endpoint. The integration code lives in
[`src/Integration/BZFlag/Bzbb/`](src/Integration/BZFlag/Bzbb/).

> The BZBB endpoint URLs are currently class constants in `BzbbApiService.php`.
> Moving them to environment variables is a planned improvement.

## How the project is laid out

Read these two files first — they're the canonical map and they're verified
against the actual code:

- [`docs/architecture/directory-map.md`](docs/architecture/directory-map.md) — what lives where
- [`docs/architecture/tech-stack.md`](docs/architecture/tech-stack.md) — versions and what is deliberately *not* used

For depth on a specific area:

| Area                         | Doc                                                                                 |
|------------------------------|-------------------------------------------------------------------------------------|
| Request flow                 | [`docs/architecture/request-lifecycle.md`](docs/architecture/request-lifecycle.md) |
| Security & voters            | [`docs/architecture/security-model.md`](docs/architecture/security-model.md)        |
| Database & migrations        | [`docs/architecture/database-and-migrations.md`](docs/architecture/database-and-migrations.md) |
| Async messaging              | [`docs/architecture/async-messaging.md`](docs/architecture/async-messaging.md)      |
| Frontend stack               | [`docs/infrastructure/frontend-stack.md`](docs/infrastructure/frontend-stack.md)    |
| BZFlag/BZBB integration      | [`docs/infrastructure/integrations-bzflag.md`](docs/infrastructure/integrations-bzflag.md) |
| Testing                      | [`docs/infrastructure/testing-guide.md`](docs/infrastructure/testing-guide.md)      |
| Domain contexts (teams, …)   | [`docs/domain/`](docs/domain/)                                                      |

If you're about to write code, there's almost certainly a pattern doc that
matches. The full task → doc routing table lives in
[`docs/INDEX.md`](docs/INDEX.md). Examples:

- Adding an entity → [`docs/patterns/add-entity.md`](docs/patterns/add-entity.md)
- Adding a route → [`docs/patterns/add-controller-action.md`](docs/patterns/add-controller-action.md)
- Adding a voter → [`docs/patterns/add-voter.md`](docs/patterns/add-voter.md)

## Code conventions

Code style is documented in
[`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md). Highlights:

- Every PHP file begins with `declare(strict_types=1);`.
- Services are `final readonly class` where possible.
- Constructor promotion, readonly properties, typed properties — everywhere.
- Prefer enums (`src/Enum/`) over string constants; `match` expressions over `switch`.
- Inject `Psr\Log\LoggerInterface` and use structured context arrays.
- Throw specific domain exceptions, not generic `\Exception`.
- No inline `style="..."` or inline `<script>` (CSP is enforced).

Naming conventions (full table in `docs/CONSTRAINTS.md`):

- Entities: `*Entity.php` — e.g. `TeamEntity`
- Form types: `*Type.php` — e.g. `TeamEditType`
- Voters: `*Voter.php` — e.g. `TeamVoter`
- DTOs: `*ViewData.php` — e.g. `TeamViewData`
- Messages/handlers: `*Message.php` / `*MessageHandler.php`

## Development workflow

```text
1. Create a branch off main.
2. Read the relevant docs/ file(s) for your task.
3. Make the change. Run tests as you go.
4. make run-tests
5. Open a PR. Describe what changed and why.
```

### Running tests

```bash
make run-tests
```

This runs PHPUnit and the Playwright E2E suite. For a single PHPUnit file:

```bash
docker compose exec php bash -c './bin/phpunit tests/Service/MessageServiceTest.php'
```

For a single Playwright spec:

```bash
docker compose exec playwright npx playwright test tests/e2e/theme.spec.ts
```

The canonical service-test shape is
[`tests/Service/MessageServiceTest.php`](tests/Service/MessageServiceTest.php).
See [`docs/infrastructure/testing-guide.md`](docs/infrastructure/testing-guide.md)
for patterns (data providers, stubs, voter assertions).

### Migrations

When you change an entity:

```bash
make php-shell
./bin/console doctrine:migrations:diff
# review the generated migration before running, then either:
exit
make migrate
# or stay in the shell and run ./bin/console doctrine:migrations:migrate -n
```

> Per [`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md), **always have the maintainer
> review a generated migration before it lands.** Migrations are an
> [escalation trigger](docs/CONSTRAINTS.md#escalation-stop-and-ask-the-user).

### Translations

User-facing strings go in
[`translations/messages+intl-icu.en.json`](translations/messages+intl-icu.en.json).
Query the file with `jq`, never load the whole thing into an editor view —
it's large.

```bash
jq '."team.invite.success"' translations/messages+intl-icu.en.json
```

See [`docs/patterns/add-translation.md`](docs/patterns/add-translation.md).

## Before you open a PR

Walk the [Definition of Done](docs/CONSTRAINTS.md#definition-of-done) checklist
in `docs/CONSTRAINTS.md`. The short version:

- [ ] `make run-tests` passes
- [ ] No new direct imports from `src/Integration/` in controllers/services
- [ ] New PHP files start with `declare(strict_types=1);`
- [ ] New routes/voters use `PermissionEnum` values
- [ ] New translations are added
- [ ] If you changed an entity, the migration is generated **and** approved
- [ ] You did not modify `web/` or `Documentation/` (legacy)
- [ ] You updated `docs/` if architecture, routing, or constraints shifted

## Asking questions

Solo project. The fastest path is to open an issue with a clear question. For
quick clarifications about intent, mention `@tstauer` in the issue.

## See also

- [`AGENTS.md`](AGENTS.md) — if you're an AI coding agent, start here
- [`docs/INDEX.md`](docs/INDEX.md) — task routing table
- [`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md) — guardrails and code standards
- [`docs/GLOSSARY.md`](docs/GLOSSARY.md) — domain vocabulary
- [`CHANGELOG.md`](CHANGELOG.md) — what has shipped
