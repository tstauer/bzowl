# BZOWL — BZFlag Open Web League

BZOWL is a league management platform for the open-source 3D tank game
[BZFlag](https://www.bzflag.org/). It hosts teams, schedules and records
matches, computes ELO rankings, and provides per-user messaging — all backed
by [BZBB](https://forums.bzflag.org/) (the BZFlag forum) for authentication.

This is **version 2.0**, a complete reimplementation of the original
[bz-owl 1.x](#project-history) project on a modern PHP / Symfony stack.

> **Status:** active development. Some CMS features from bz-owl 1.x (the
> dynamic-page editor and add-on system) are **not yet ported** to 2.0. See
> [`CHANGELOG.md`](CHANGELOG.md) for what has landed so far.

## Tech Stack

- **PHP 8.4** with `declare(strict_types=1);` enforced everywhere
- **Symfony 8.1** (server-rendered Twig, no REST/GraphQL API)
- **Doctrine ORM 3** on **MySQL 8.0** (tables prefixed `bzowl_`)
- **Asset Mapper + Stimulus + Turbo** frontend (no Webpack, no npm for the app)
- **Symfony Messenger** with Doctrine transport for async work
- **PHPUnit + Playwright** test coverage, **Zenstruck Foundry** fixtures
- **Docker Compose** for local development

For a full list, see [`docs/architecture/tech-stack.md`](docs/architecture/tech-stack.md).

## Quickstart (Local Development)

Requires Docker and Docker Compose.

```bash
git clone <repo-url> bzowl
cd bzowl
make build           # build the PHP image
make up              # start the containers (mysql, php, nginx, mailpit, playwright)
make install         # composer install inside the PHP container
make migrate         # run Doctrine migrations
make fixtures-load   # optional: seed demo users and data
```

Run `make help` for the full list of targets.

Open <http://localhost> in a browser. To log in locally without a real BZBB
account, the fixture seeds these users:

| Username    | Password | Role          |
|-------------|----------|---------------|
| `admin`     | `admin`  | `ROLE_ADMIN`  |
| `testuser`  | `test`   | regular user  |
| `ts`        | `test`   | regular user, linked to BZBB id 1194 |

The Mailpit web UI (sent-mail inbox for dev) lives at <http://localhost:8025>.

## Where to Find Things

| If you are...                          | Read                                                                 |
|----------------------------------------|----------------------------------------------------------------------|
| A new developer joining the project    | [`CONTRIBUTING.md`](CONTRIBUTING.md)                                 |
| An AI coding agent                     | [`AGENTS.md`](AGENTS.md) (which routes into [`docs/`](docs/INDEX.md))|
| Looking for the project history        | [`CHANGELOG.md`](CHANGELOG.md)                                       |
| Installing on a server                 | [`docs/operations/install.md`](docs/operations/install.md)           |
| Looking for a specific term            | [`docs/GLOSSARY.md`](docs/GLOSSARY.md)                               |

## Project History

BZOWL is the successor to **bz-owl 1.x** (2010–2014), the original league
website built on PHP 5.3, Smarty 3, a custom CMS, and a homegrown add-on
loader. The legacy code is preserved read-only under
[`web/`](web/) during the transition, and the legacy installation/development
notes are archived under [`Documentation/`](Documentation/). Release notes for
both eras live in [`CHANGELOG.md`](CHANGELOG.md).

## License

See [`LICENSE`](LICENSE).
