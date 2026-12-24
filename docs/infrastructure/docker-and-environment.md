# Docker and Environment

## Docker Services

The project uses Docker Compose (`compose.yml`) with the following services on a shared
`bzowl-net` bridge network:

| Service      | Image / Build                          | Purpose                |
|--------------|----------------------------------------|------------------------|
| `php`        | Built from `docker/php/Dockerfile` (PHP-FPM 8.4) | Application runtime    |
| `worker`     | Same build as `php`                    | Messenger worker       |
| `mysql`      | MySQL 8.0                              | Database               |
| `nginx`      | Alpine-based Nginx                     | Web server (port 80)   |
| `mailer`     | Mailpit                                | Keeps every e-mail of the dev website; its inbox is on the host port of `docker compose port mailer 8025` |
| `playwright` | `mcr.microsoft.com/playwright:v1.59.1-jammy` | E2E testing      |

### PHP Container

- Container name: `bzowl-php`
- Mounts the project root at `/var/www/html`
- Includes Xdebug configuration for step debugging

### Worker

- Container name: `bzowl-worker`; same image, mounts and environment as `php`, Xdebug off
- Runs `bin/console messenger:consume async email` all the time, so queued messages (team
  invitations, mails) are handled without anyone starting a worker
- A worker keeps the code it started with. It ends every minute (`--time-limit=60`) and
  `restart: unless-stopped` starts it again with the current code;
  `docker compose restart worker` does so at once
- Output: `docker compose logs -f worker`
- See [Async Messaging](../architecture/async-messaging.md#running-the-worker)

### MySQL

- Has a healthcheck; `php` and `worker` start once it answers
- Exposed on port 3306
- Data persisted at `docker/data/mysql/`
- Environment sourced from `.env.docker`

### Nginx

- Exposed on port 80
- Configuration: `docker/nginx/nginx.conf`; after a change: `docker compose restart nginx`
- Sends pages, styles, and scripts compressed (gzip), and lets browsers keep `/assets/`
  for a year: the file names change with the content. `tests/e2e/web_server.spec.ts` checks both

### Playwright

- Sleeps until explicitly invoked for test runs

## Makefile Commands

| Command              | Description                                                       |
|----------------------|-------------------------------------------------------------------|
| `make build`         | Build Docker images                                               |
| `make up`            | Start containers (`docker compose up -d`)                         |
| `make down`          | Stop containers                                                   |
| `make install`       | Run `composer install` in PHP container and `npm ci` in playwright container                           |
| `make php-shell`     | Open bash shell in PHP container                                  |
| `make migrate`       | Run pending Doctrine migrations                                   |
| `make fixtures-load` | Load demo fixtures (dev only; purges existing data)               |
| `make db-reset`      | Drop, recreate, migrate, and load fixtures (DEV ONLY — destroys all data) |
| `make run-tests`     | Run PHPUnit and Playwright tests                                  |
| `make help`          | List all available commands                                       |

## Environment Files

| File           | Purpose                                    | Git-tracked |
|----------------|--------------------------------------------|-------------|
| `.env`         | Default values for all environments        | Yes         |
| `.env.local`   | Local overrides                            | No          |
| `.env.docker`  | Docker-specific configuration              | Yes         |
| `.env.test`    | Test environment overrides                 | Yes         |
| `.env.dev`     | Development overrides                      | Yes         |

Symfony loads these in order, with later files overriding earlier ones.
`.env.local` is never committed and is the right place for secrets during development.

Agent rule: do not read `.env.local` or any other uncommitted environment file that may
contain secrets. Use `.env`, `.env.dev`, `.env.test`, and `.env.docker` for documented
defaults, and ask the user if a task truly requires private local values.

## Key Environment Variables

| Variable                  | Example Value                              |
|---------------------------|--------------------------------------------|
| `APP_ENV`                 | `dev`, `test`, or `prod`                   |
| `APP_SECRET`              | Random hex string                          |
| `DATABASE_URL`            | `mysql://...`                              |
| `MESSENGER_TRANSPORT_DSN` | `doctrine://default?auto_setup=0`          |
| `MAILER_DSN`              | `null://null` (tests: no e-mail is made); `.env.dev` points to Mailpit |
| `MAILER_FROM`             | `BZOWL <no-reply@example.org>`             |
| `APP_SHARE_DIR`           | `var/share`                                |

## One-Off Tool Containers

When a task needs a CLI tool that is missing on the host (for example `potrace` for
bitmap-to-SVG tracing), run it in a throwaway container instead of installing the
tool on the host. This keeps the host machine clean, and the command stays
reproducible.

```bash
# Example: trace a bitmap with potrace (alpine image pulled once, package installed per run)
docker run --rm -v "$PWD/in:/in" -v "$PWD/out:/out" alpine:latest \
  sh -c 'apk add --no-cache potrace && potrace -s -o /out/icon.svg /in/icon.pbm'
```

- Check the daemon is up with `docker info` before relying on this.
- Mount only the folders the task needs, and always pass `--rm` so containers do not
  pile up.
- One-off containers are independent of the project's Compose services. Changes to
  `compose.yml` or `docker/` build files still need explicit user approval (see
  [../CONSTRAINTS.md](../CONSTRAINTS.md)).

## See also

- [Frontend Stack](frontend-stack.md) -- asset pipeline and JS framework details
- [Testing Guide](testing-guide.md) -- running tests inside Docker
