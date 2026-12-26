# Installing BZOWL on a Server

This guide is for **operators** deploying BZOWL to a server, not for local
development. For local dev, see [`CONTRIBUTING.md`](../../CONTRIBUTING.md).

> **Agent safety note.** This file documents production-impacting operations.
> Do not run install, migration, cache clear, worker, fixture, environment, or
> deployment commands from this guide unless the user explicitly asks for that
> operation and confirms the target environment.

> **Honesty note.** BZOWL 2.0 is under active development and a polished
> production deployment story does not yet exist. This guide documents the
> *currently supported* steps — Docker-based, mirroring the dev environment —
> and flags known gaps under [Known gaps](#known-gaps) at the end. Adapt the
> instructions to your hosting environment.

## Requirements

The application itself needs:

- **PHP 8.4+** with the Symfony-standard extensions
- **MySQL 8.0** (the schema uses the `bzowl_` table prefix; configured in
  `config/packages/doctrine.yaml`)
- A web server that can serve a Symfony app (the repo ships an Nginx config at
  [`docker/nginx/nginx.conf`](../../docker/nginx/nginx.conf) you can use as a
  reference)
- A worker process (under a process supervisor, or cron with `flock`) to
  consume Symfony Messenger jobs from the Doctrine transport; one is enough,
  several may run side by side
- Outbound HTTPS access to `my.bzflag.org` and `forums.bzflag.org` for the
  BZBB authentication and profile lookups
- An SMTP relay (or a mail-catcher in staging) for outbound mail; Symfony
  Mailer is configured via `MAILER_DSN`

The simplest supported deployment reuses the development `compose.yml` stack
(mysql, php-fpm, nginx, mailpit). For a *real* production deployment you will
likely want to:

- Replace the dev Mailpit with a real SMTP relay
- Replace the dev MySQL container with a managed database
- Add a TLS-terminating proxy (e.g. an external Nginx, Caddy, or load balancer)
- Run Messenger workers under a process supervisor

A production-specific Docker image and orchestration manifest are **not yet
shipped** — see [Known gaps](#known-gaps).

## Step-by-step

### 1. Acquire the source

```bash
git clone <repo-url> bzowl
cd bzowl
```

For production, check out a tagged release once 2.0.0 ships. Until then, pin
to a known-good commit on `main`.

### 2. Configure environment

Copy `.env.docker.dist` to `.env.docker` and adjust:

```env
MYSQL_DATABASE=bzowl
MYSQL_ROOT_PASSWORD=<strong-random-secret>
MYSQL_ROOT_HOST=%
```

Create `.env.local` for application-level configuration that should **not** be
committed:

```env
APP_ENV=prod
APP_SECRET=<32+ random hex characters>
DATABASE_URL="mysql://root:<password>@mysql:3306/bzowl?serverVersion=8.0&charset=utf8mb4"
MAILER_DSN=smtp://user:pass@smtp.example.com:587
MAILER_FROM="BZOWL <no-reply@league.example.com>"
MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0
DEFAULT_URI=https://league.example.com
SYMFONY_TRUSTED_HOSTS='^league\.example\.com$'
```

Keep `charset=utf8mb4` in `DATABASE_URL`: with `charset=utf8`, saving a text with an
emoji ends in an error 500.
`DEFAULT_URI` is the canonical public address: links in private messages and
e-mail are built from it (`src/Service/SiteUrlGenerator.php`).
`MAILER_FROM` is who e-mails to players come from. The mail server has to allow
that address, and its domain needs SPF and DKIM records, or the e-mails end up
as spam. Without a mail server (`MAILER_DSN` empty or `null://null`) the website
offers no e-mail at all. Keep `APP_SECRET`: a new one ends every link in e-mails
already sent.
`SYMFONY_TRUSTED_HOSTS` makes Symfony refuse any other `Host` header with a 400,
so a forged host cannot reach absolute links or cached pages. Write it by hand
to match `DEFAULT_URI`: each entry is an anchored regular expression, with the
dots escaped (`league.example.com` unescaped would also match
`league-example.com`); several hosts are separated by commas. Leave it unset in
development, the tests and the e2e stack, which use `localhost` and `nginx`.

> **Never commit `.env.local`** or any file containing secrets. See
> [`docs/CONSTRAINTS.md`](../CONSTRAINTS.md) for the project rules.

### 3. Install dependencies

```bash
make build
make up
docker compose exec php bash -c 'composer install --no-dev --optimize-autoloader'
```

### 4. Run migrations

```bash
docker compose exec php bash -c './bin/console doctrine:migrations:migrate -n --env=prod'
```

Do **not** run `doctrine:fixtures:load` on production — fixtures create
known-password demo accounts and are intended for development only.

### 5. Compile assets

The frontend pipeline uses Symfony Asset Mapper (no Webpack, no npm for the
application itself). Compile the asset map for production:

```bash
docker compose exec php bash -c './bin/console asset-map:compile --env=prod'
docker compose exec php bash -c './bin/console cache:clear --env=prod'
```

### 6. File permissions

Two directories need to be writable by the PHP process:

- `var/` — Symfony cache and logs
- `var/share/` (the value of `APP_SHARE_DIR` in `.env`) — file storage backing
  user and team avatar uploads via Flysystem

Make sure the user running PHP-FPM (`www-data` in the shipped Dockerfile) owns
or can write both.

### 7. Run the Messenger worker

Symfony Messenger uses the Doctrine transport by default. A worker must be
running for async jobs (team-invitation notifications, etc.) to be processed.

The shipped `compose.yml` is the development stack and starts one as its
`worker` service, with a one-minute time limit so that code changes arrive.
Outside that stack, run:

```bash
docker compose exec php bash -c './bin/console messenger:consume async email --time-limit=3600'
```

Keep that order: the worker empties `async` before it takes from `email`, so a mail
server that hangs does not hold up team invitations.

Under a process supervisor in production, restart the worker every hour
(`--time-limit=3600`) to avoid memory leaks accumulating in long-lived PHP
processes. A supervisor unit/file is **not yet shipped**; see
[Known gaps](#known-gaps).

One worker is enough. Several may run side by side: the transport hands each
message to one of them, and the invitation handlers lock what they change (see
[../architecture/async-messaging.md](../architecture/async-messaging.md)).
With cron instead of a supervisor, wrap the command in `flock`, so a slow run
is not joined by a new one every minute (a matter of load, not of correctness):

```bash
flock -n /tmp/bzowl-worker.lock docker compose exec -T php ./bin/console messenger:consume async email --time-limit=50
```

A worker that stops in the middle of a message (killed, out of memory) leaves
it reserved; the transport hands it out again after `redeliver_timeout`, one
hour by default. On deploy, `bin/console messenger:stop-workers` asks running
workers to finish their current message and exit, so they come back with the
new code.

### 8. Reverse-proxy and TLS

The bundled Nginx (`docker/nginx/nginx.conf`) listens on plain HTTP only. For
production, put a TLS-terminating proxy in front of it (external Nginx, Caddy,
Traefik, or a managed load balancer) and forward to the `nginx` container on
port 80.

Make sure your proxy sets:

- `X-Forwarded-Proto: https`
- `X-Forwarded-Host` to the public hostname
- `X-Forwarded-For` to the client IP
- A `Host` header matching `DEFAULT_URI`

Symfony only reads these headers from trusted proxies. Set
`SYMFONY_TRUSTED_PROXIES` to the proxy's address (or `private_ranges` when the
proxy reaches the container over a private network). Without it, the BZBB login
sees the proxy's IP instead of the player's and cannot bind the login token to
the player's IP.

Behind a trusted proxy, `SYMFONY_TRUSTED_HOSTS` is checked against
`X-Forwarded-Host`, so the proxy must send the public name there. Have the proxy
answer other names itself (a 301 to the main host, or close the connection)
rather than pass them on, and let health checks send the real `Host`.

When the proxy cannot reach BZOWL, it should answer addresses below `/api/` with a
sentence as plain text, not with a page in HTML. The bundled Nginx does the same when PHP
is down: old game server plugins show a text to the players, and nobody would notice a lost
match otherwise ([match-api-v0.md](../infrastructure/match-api-v0.md)).

## Verifying the install

After the steps above:

1. Visit `DEFAULT_URI` — you should see the home page.
2. Visit the login page and confirm you are redirected to
   `my.bzflag.org/weblogin.php?…` (the BZBB integration).
3. Complete a real BZBB login round-trip. The first login auto-creates the
   `UserEntity` row.
4. Trigger a team invitation (or any async action) and confirm the Messenger
   worker logs picking up the job.

## BZBB integration

Authentication is delegated to BZBB
([forums.bzflag.org](https://forums.bzflag.org/)). The integration is in
[`src/Integration/BZFlag/Bzbb/`](../../src/Integration/BZFlag/Bzbb/):

- `BzbbAuthenticator` — Symfony custom authenticator
- `BzbbApiService` — talks to `my.bzflag.org/weblogin.php` and the BZBB DB
  endpoint to validate the returned token

> **Known limitation.** The BZBB endpoint URLs are currently hardcoded as
> class constants in `BzbbApiService.php`. To point at a different BZBB host
> (staging, mirror, etc.), edit the constants. Promoting these to environment
> variables is a planned improvement.

## Known gaps

These are real limitations in the current deployment story. They're listed
here so operators don't waste time looking for what isn't there.

- **No production-specific Docker image.** The shipped `docker/php/Dockerfile`
  installs Xdebug and is tuned for development. A `prod` build target is not
  yet defined.
- **No supervisor/systemd unit for the Messenger worker.** You will need to
  write one. Use `docker compose exec php ./bin/console messenger:consume
  async email --time-limit=3600` as the command, restart on exit.
- **BZBB endpoint URLs are not configurable via environment.** See above.
- **No automated backup workflow** for the MySQL volume or the `var/share/`
  upload directory.
- **No CDN integration** for static assets. Asset Mapper outputs versioned
  files under `public/assets/` after `asset-map:compile`. The bundled Nginx
  sends them compressed and with a cache time of one year; with your own server
  or a CDN, do the same.
- **No first-class HTTPS configuration** inside the repo. Terminate TLS in
  your proxy.
- **The legacy `web/` directory** is preserved during transition. It should
  **not** be exposed by the production web server. The Nginx config under
  `docker/nginx/` already only serves `public/`; if you write your own server
  config, make sure `web/` is not reachable.

If you build one of these out and want to upstream it, see
[`CONTRIBUTING.md`](../../CONTRIBUTING.md).

## See also

- [`README.md`](../../README.md) — project overview and dev quickstart
- [`CONTRIBUTING.md`](../../CONTRIBUTING.md) — developer onboarding
- [`docs/architecture/tech-stack.md`](../architecture/tech-stack.md) — versions
- [`docs/architecture/async-messaging.md`](../architecture/async-messaging.md) — Messenger details
- [`docs/infrastructure/docker-and-environment.md`](../infrastructure/docker-and-environment.md) — dev environment
- [`docs/infrastructure/integrations-bzflag.md`](../infrastructure/integrations-bzflag.md) — BZBB/BZFlag integration
