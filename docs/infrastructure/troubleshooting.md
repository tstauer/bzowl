# Troubleshooting / FAQ

Common failure modes in the development environment and their fixes. Check here
**before** debugging from scratch — most loops agents get stuck in are listed below.

## Docker / Environment

### `docker compose exec` fails ("service is not running" / "no such service")

The containers are not up. Start them first:

```bash
make up
```

Then confirm with `docker compose ps` — the `php`, `database`, and (for E2E) `playwright`
services must be running. If a container keeps restarting, inspect
`docker compose logs <service>`.

### Dependencies missing (`vendor/` empty, class not found — or `node_modules/` empty, Playwright tools/E2E tests fail with `Cannot find package '@playwright/test'`)

```bash
make install
```

This restores both Composer (`vendor/`) and npm (`node_modules/`) dependencies.

### Database connection refused

The `database` container may still be initializing. Wait a few seconds and retry, or check
`docker compose logs database`. Never edit `.env*` files to "fix" this — see
[../CONSTRAINTS.md](../CONSTRAINTS.md).

## Database

### Schema out of sync (`Unknown column`, `Table doesn't exist`)

Pending migrations. In dev only:

```bash
make migrate
```

For a broken dev database, `make db-reset` rebuilds it from scratch — **it destroys all
data**, so confirm the environment (and ask the user) first.

### `doctrine:schema:validate` reports mapping errors

An entity attribute does not match the migrations. Fix the entity mapping or generate a
migration (`doctrine:migrations:diff` requires user approval — see
[../CONSTRAINTS.md](../CONSTRAINTS.md)).

## Async / Messenger

### Message dispatched but nothing happens

Messenger uses the Doctrine transport; messages queue in the database until a worker
consumes them. The dev stack runs one as the `worker` service. Check that it is up and
what it says:

```bash
docker compose ps worker
docker compose logs --tail=50 worker
```

A worker that restarts over and over usually cannot reach the database, or the
migrations have not run yet (the transport's table comes from them).

Check for stuck/failed messages with `./bin/console messenger:stats` and
`./bin/console messenger:failed:show`.

### A handler still runs the old code

A worker keeps the code it started with. The `worker` service ends every minute and
comes back with the current code; `docker compose restart worker` does so at once.

### Step debugging a handler

The `worker` service runs with Xdebug off. Stop it and handle one message by hand in the
`php` container:

```bash
docker compose stop worker
docker compose exec -e XDEBUG_TRIGGER=1 php bin/console messenger:consume async email --limit=1 -vv
docker compose start worker
```

## Tests

### Playwright fails with "browser not found" or connection errors

E2E tests run **inside the `playwright` container**, never on the host:

```bash
docker compose exec playwright npx playwright test
```

If browsers are missing in the container, reinstall them:
`docker compose exec playwright npx playwright install`.

### PHPUnit fails with database errors

The test database schema may be stale. PHPUnit tests run in the `php` container via
`make run-tests`; fixtures/factories are documented in
[fixtures-and-factories.md](fixtures-and-factories.md).

### A test fails and the cause is unclear

Follow the Failure Triage rules in [../patterns/add-test.md](../patterns/add-test.md):
after ~3 unsuccessful fix attempts, stop and report. Never skip or delete tests.

## Frontend

### CSS changes not visible

After SCSS changes, run `make install` — its `composer install` triggers the
`auto-scripts` in `composer.json`, which recompiles the SCSS **and** clears the
cache. A standalone `./bin/console sass:build` compiles the SCSS but the stale
cache can keep serving the old CSS. There is **no npm build** — see
[frontend-stack.md](frontend-stack.md).

### JS changes not picked up / import errors

Asset Mapper serves files directly; check `importmap.php` for third-party packages and
clear the Symfony cache if mappings look stale:
`docker compose exec php bash -c './bin/console cache:clear'`.

### Inline style/script blocked

The Content Security Policy rejects inline `style="..."` and `<script>` tags by design.
Move styles into SCSS and scripts into Stimulus controllers — do not weaken the CSP.

## Docs

### A documented path, class, or command does not exist

Trust the repository over the doc, finish the task with the real names, and flag or fix
the stale doc. Run the docs linter to find other drift:

```bash
make lint-docs
```

## See also

- [docker-and-environment.md](docker-and-environment.md) -- containers, Makefile, env vars
- [testing-guide.md](testing-guide.md) -- PHPUnit + Playwright setup
- [../CONSTRAINTS.md](../CONSTRAINTS.md) -- escalation rules and destructive-operation policy
