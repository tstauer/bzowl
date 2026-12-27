# Production Overview: What Runs Where, Upgrades, Rollback

Operator-facing companion to [install.md](install.md).

> **Agent safety note.** Everything in this file is documentation, not approval.
> Never run production-impacting commands (deploys, migrations, cache clears,
> workers, environment changes) unless the user explicitly asks for that
> operation and confirms the target environment. See
> [../CONSTRAINTS.md](../CONSTRAINTS.md).

> **Honesty note.** BZOWL 2.0 has no polished production pipeline yet
> (see the "Known gaps" section in [install.md](install.md)). This overview
> documents the currently supported Docker-based deployment and a conservative
> manual upgrade procedure.

## What runs in production

The supported deployment reuses the `compose.yml` stack:

| Process / container | Role                                                          |
|---------------------|---------------------------------------------------------------|
| `nginx`             | Web server; serves `public/` and proxies PHP to php-fpm       |
| `php` (php-fpm)     | The Symfony application (PHP 8.4)                             |
| `database` (MySQL)  | Application data, `bzowl_`-prefixed tables; also the Messenger Doctrine transport queue |
| Messenger worker    | `bin/console messenger:consume async email` under a process supervisor (or cron with `flock`, see [install.md](install.md#7-run-the-messenger-worker)) — **required**, async features silently stall without it; one is enough, several may run side by side |
| Mail transport      | Real SMTP relay in production (Mailpit is dev-only), via `MAILER_DSN` |

External dependencies: outbound HTTPS to `my.bzflag.org` and
`forums.bzflag.org` (BZBB authentication and profile lookups). If BZBB is
unreachable, logins fail; local data is unaffected.

## Upgrade procedure (manual, conservative)

1. **Back up first.** Dump the database (`mysqldump`) and note the currently
   deployed commit (`git rev-parse HEAD`).
2. **Fetch the new version.** Check out the target tag or known-good commit.
3. **Install dependencies.** `composer install --no-dev --optimize-autoloader`
   in the php container.
4. **Review pending migrations before running them.**
   `bin/console doctrine:migrations:status`, then read the new migration files.
   Only then `bin/console doctrine:migrations:migrate`.
   First upgrade after the migration rollup (baseline `Version20260918182715`):
   the production schema already matches the baseline, so adopt it instead of
   running it — `bin/console doctrine:migrations:sync-metadata-storage`, then
   `bin/console doctrine:migrations:version --add --all`. Skipping this makes
   the next `migrate` try to re-create existing tables.
5. **Rebuild caches and assets.** `bin/console cache:clear` and
   `bin/console asset-map:compile` (plus `bin/console sass:build` if SCSS changed).
6. **Restart the Messenger worker** so it picks up new code — workers keep the
   old code in memory until restarted. `bin/console messenger:stop-workers`
   asks them to finish their current message and exit.
7. **Verify.** Follow "Verifying the install" in [install.md](install.md):
   homepage loads, login works, worker consumes messages.

## Rollback

- **Code:** check out the previously deployed commit recorded in step 1, rerun
  `composer install`, clear caches, restart the worker.
- **Database:** Doctrine migrations have `down()` methods, but do **not** rely
  on them blindly — some data changes are irreversible. Prefer restoring the
  pre-upgrade dump when a migration is involved.
- **Rule of thumb:** never roll back code to a version older than the current
  database schema without also restoring the matching database backup.

## Routine operations

| Task                        | Command (php container)                                |
|-----------------------------|--------------------------------------------------------|
| Check queue backlog         | `bin/console messenger:stats`                          |
| Inspect failed messages     | `bin/console messenger:failed:show`                    |
| Retry failed messages       | `bin/console messenger:failed:retry`                   |
| Clear application cache     | `bin/console cache:clear`                              |
| Check migration status      | `bin/console doctrine:migrations:status`               |
| Regular upkeep              | `bin/console app:maintenance`                          |

The logs are in `var/log/`, one file a day, 30 of each kind: `prod.errors` for failures,
`prod.match_api` for what game servers sent and what became of it
([match-api.md](../infrastructure/match-api.md#the-log)).

Never load fixtures (`doctrine:fixtures:load`) in production — it purges data.

`app:maintenance` deletes for good what nobody can reach any more; so far private messages
nobody holds a copy of ([messaging.md](../domain/messaging.md)). It prints counts only. Nothing
schedules it: run it by hand, or from cron, as often as you like.

## See also

- [install.md](install.md) -- full install steps, verification, known gaps
- [../infrastructure/docker-and-environment.md](../infrastructure/docker-and-environment.md) -- container stack details
- [../architecture/async-messaging.md](../architecture/async-messaging.md) -- why the worker matters
