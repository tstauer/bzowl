# BZOWL Documentation Index

This is the entry point for all documentation. Keep context focused: read the global
constraints first, then only the task-specific files you need.

> **Heads-up for agents:** the active project docs live in lowercase `docs/` (this folder).
> The capitalized `Documentation/` folder at repo root holds **legacy** bz-owl files
> (`INSTALL`, `DEVINFO`, `TODO`) from the pre-Symfony era. Do **not** read those
> for guidance and do **not** edit them. Release notes were graduated to
> [`CHANGELOG.md`](../CHANGELOG.md) at the repo root. See [CONSTRAINTS.md](CONSTRAINTS.md).

## Project Facts

> PHP 8.4 · Symfony 8.1 · MySQL (`bzowl_` table prefix) · Asset Mapper + Stimulus + Turbo (no npm build)
> Tests: `make run-tests` (static analysis + PHPUnit + Playwright E2E in `tests/e2e/`) · Fixtures: Zenstruck Foundry
> Docs lint: `make lint-docs` · Full stack details: [architecture/tech-stack.md](architecture/tech-stack.md)

## Quick Start

Always read:

- [CONSTRAINTS.md](CONSTRAINTS.md) -- Global prohibitions and guardrails

Reach for these when needed:

- [GLOSSARY.md](GLOSSARY.md) -- Domain vocabulary (BZFlag, BZBB, ELO, story, voter, ...)
- [architecture/directory-map.md](architecture/directory-map.md) -- Where files go
- [architecture/tech-stack.md](architecture/tech-stack.md) -- What technologies are used

## Agent Workflow

Use this sequence for agentic coding tasks:

1. Read [CONSTRAINTS.md](CONSTRAINTS.md).
2. Select only the task-specific docs from the routing table below.
3. Verify referenced files, classes, commands, and fields against the repository with
   targeted reads before citing or editing them.
4. If the task touches architecture, security, external integrations, database schema,
   migrations, deployment, or environment files, stop and propose options before editing
   or running commands that change state.
5. After code changes, run `make run-tests` unless the user explicitly limits the task to
   documentation or review only.
6. After editing anything in `docs/`, `AGENTS.md`, or `CLAUDE.md`, run `make lint-docs`
   to catch broken links and stale path references.

## Task Routing

| I need to...                              | Read these files                                                          |
|-------------------------------------------|---------------------------------------------------------------------------|
| Add a new database entity                 | [patterns/add-entity.md](patterns/add-entity.md), [architecture/database-and-migrations.md](architecture/database-and-migrations.md) |
| Add a new page/route                      | [patterns/add-controller-action.md](patterns/add-controller-action.md), [patterns/add-twig-template.md](patterns/add-twig-template.md) |
| Add a form                                | [patterns/add-form-type.md](patterns/add-form-type.md)                    |
| Add authorization rules                   | [patterns/add-voter.md](patterns/add-voter.md), [architecture/security-model.md](architecture/security-model.md) |
| Add a service                             | [patterns/add-service.md](patterns/add-service.md)                        |
| Add a background/async operation          | [patterns/add-async-command.md](patterns/add-async-command.md), [architecture/async-messaging.md](architecture/async-messaging.md) |
| Add or modify a domain event / subscriber | [patterns/add-async-command.md](patterns/add-async-command.md) (events section), real examples in `src/Event/` and `src/Subscriber/` |
| Add or modify a Doctrine entity listener  | `src/EntityListener/TeamEntityListener.php` as the canonical example, [architecture/database-and-migrations.md](architecture/database-and-migrations.md) |
| Add a view data DTO                       | [patterns/add-dto.md](patterns/add-dto.md)                                |
| Paginate a list                           | [patterns/add-paginated-list.md](patterns/add-paginated-list.md)          |
| Add frontend interactivity (JS)           | [patterns/add-stimulus-controller.md](patterns/add-stimulus-controller.md), [infrastructure/frontend-stack.md](infrastructure/frontend-stack.md) |
| Add or modify a theme                     | [patterns/add-scss-theme.md](patterns/add-scss-theme.md)                  |
| Change UI, templates, or components       | [design/daylight.md](design/daylight.md) (design rules), [patterns/add-twig-template.md](patterns/add-twig-template.md) |
| Show a date or time                       | [patterns/add-twig-template.md](patterns/add-twig-template.md#dates-and-times) |
| Change theme switching behavior           | `assets/controllers/theme_controller.js` + `src/Subscriber/ThemeSubscriber.php` |
| Write or run tests                        | [patterns/add-test.md](patterns/add-test.md), [infrastructure/testing-guide.md](infrastructure/testing-guide.md) |
| Add a translation string                  | [patterns/add-translation.md](patterns/add-translation.md)                |
| Work on user features                     | [domain/users.md](domain/users.md)                                        |
| Work on team features                     | [domain/teams.md](domain/teams.md)                                        |
| Work on match/ELO features                | [domain/matches.md](domain/matches.md)                                    |
| Work on seasons, standings, or activity   | [domain/seasons.md](domain/seasons.md)                                    |
| Work on server features                   | [domain/servers.md](domain/servers.md)                                    |
| Work on the messaging system              | [domain/messaging.md](domain/messaging.md)                                |
| Work on CMS/static pages                  | [domain/static-pages.md](domain/static-pages.md)                          |
| Work on news features                     | [domain/news.md](domain/news.md)                                          |
| Work with Docker/environment              | [infrastructure/docker-and-environment.md](infrastructure/docker-and-environment.md) |
| Debug a broken dev environment / stuck test | [infrastructure/troubleshooting.md](infrastructure/troubleshooting.md)  |
| Install BZOWL on a server (operator)      | [operations/install.md](operations/install.md)                            |
| Take over the data of an old website      | [operations/import.md](operations/import.md)                              |
| Understand/upgrade a production deployment | [operations/production-overview.md](operations/production-overview.md)    |
| Onboard as a new Symfony developer        | [`../CONTRIBUTING.md`](../CONTRIBUTING.md)                                 |
| Work with BZFlag integration              | [infrastructure/integrations-bzflag.md](infrastructure/integrations-bzflag.md) |
| Work on the match API for game servers    | [intent/match-api.md](intent/match-api.md) (why), [infrastructure/match-api.md](infrastructure/match-api.md) (the contract), [infrastructure/match-api-game-server.md](infrastructure/match-api-game-server.md) (what a game server can deliver, and the decisions for the plugin), [gameserver/leagueMatches](../gameserver/leagueMatches/README.md) (the plugin, for operators), [infrastructure/match-api-v0.md](infrastructure/match-api-v0.md) (the format from before it) |
| Add file uploads                          | [infrastructure/file-storage.md](infrastructure/file-storage.md)          |
| Add test data/fixtures                    | [infrastructure/fixtures-and-factories.md](infrastructure/fixtures-and-factories.md) |
| Understand the request flow               | [architecture/request-lifecycle.md](architecture/request-lifecycle.md)      |
| Understand the security system            | [architecture/security-model.md](architecture/security-model.md)           |

## Full File Catalog

This catalog is for routing. If an exact file count or class list matters for a task,
verify it with `ls` or `rg` before relying on it.

### Root
- [CONSTRAINTS.md](CONSTRAINTS.md) -- Global prohibitions and guardrails (read for every task)
- [GLOSSARY.md](GLOSSARY.md) -- Domain vocabulary (BZFlag/BZBB/ELO/voter/story/...)

### Architecture
- [architecture/tech-stack.md](architecture/tech-stack.md) -- PHP 8.4, Symfony 8.1, Doctrine, and what is NOT used
- [architecture/directory-map.md](architecture/directory-map.md) -- Every directory and its contents
- [architecture/request-lifecycle.md](architecture/request-lifecycle.md) -- HTTP request flow through the stack
- [architecture/security-model.md](architecture/security-model.md) -- Authentication, roles, permissions, voters
- [architecture/database-and-migrations.md](architecture/database-and-migrations.md) -- Doctrine conventions and migration workflow
- [architecture/async-messaging.md](architecture/async-messaging.md) -- Symfony Messenger pattern

### Domain Contexts
- [domain/users.md](domain/users.md) -- UserEntity, profiles, external BZBB auth
- [domain/teams.md](domain/teams.md) -- Teams, invitations, membership lifecycle, ELO
- [domain/matches.md](domain/matches.md) -- Matches, results, ELO rating system
- [domain/seasons.md](domain/seasons.md) -- Calendar-quarter seasons, standings, activity scores
- [domain/servers.md](domain/servers.md) -- BZFlag game server management
- [domain/messaging.md](domain/messaging.md) -- Internal messaging with threading
- [domain/static-pages.md](domain/static-pages.md) -- CMS pages and dynamic routing
- [domain/news.md](domain/news.md) -- News system (entity, permissions, rendering, legacy import)

### Intent
- [intent/match-api.md](intent/match-api.md) -- Match API for game servers: what it is for, and the reason behind each decision

### Design
- [design/daylight.md](design/daylight.md) -- Daylight design system: binding UI rules, colours, typography

### How-To Patterns
- [patterns/add-entity.md](patterns/add-entity.md) -- New Doctrine entity + repository + migration
- [patterns/add-controller-action.md](patterns/add-controller-action.md) -- New route + controller method
- [patterns/add-form-type.md](patterns/add-form-type.md) -- New Symfony form type
- [patterns/add-voter.md](patterns/add-voter.md) -- New security voter
- [patterns/add-service.md](patterns/add-service.md) -- New service class
- [patterns/add-async-command.md](patterns/add-async-command.md) -- New Message + MessageHandler pair
- [patterns/add-dto.md](patterns/add-dto.md) -- New view data DTO
- [patterns/add-paginated-list.md](patterns/add-paginated-list.md) -- Paginated list with the shared `ListPaginator`
- [patterns/add-twig-template.md](patterns/add-twig-template.md) -- New page or component template
- [patterns/add-stimulus-controller.md](patterns/add-stimulus-controller.md) -- New Stimulus JS controller
- [patterns/add-scss-theme.md](patterns/add-scss-theme.md) -- New UI theme
- [patterns/add-test.md](patterns/add-test.md) -- PHPUnit and Playwright tests
- [patterns/add-translation.md](patterns/add-translation.md) -- New translation key

### Operations
- [operations/install.md](operations/install.md) -- Server install for operators (production deployment)
- [operations/import.md](operations/import.md) -- Taking over the data of an old league website
- [operations/production-overview.md](operations/production-overview.md) -- What runs in prod, upgrade and rollback procedure

### Infrastructure
- [infrastructure/docker-and-environment.md](infrastructure/docker-and-environment.md) -- Docker, Makefile, env vars
- [infrastructure/frontend-stack.md](infrastructure/frontend-stack.md) -- Asset Mapper, Stimulus, SCSS, Turbo
- [infrastructure/integrations-bzflag.md](infrastructure/integrations-bzflag.md) -- BZFlag/BZBB external integration
- [infrastructure/match-api.md](infrastructure/match-api.md) -- Match API for game servers: specification v1 and implementation status
- [infrastructure/match-api-v0.md](infrastructure/match-api-v0.md) -- Match reports from the game server plugin from before the match API
- [infrastructure/match-api-game-server.md](infrastructure/match-api-game-server.md) -- Where a BZFlag game server gets each field of the match API from
- [infrastructure/file-storage.md](infrastructure/file-storage.md) -- Flysystem avatar uploads
- [infrastructure/fixtures-and-factories.md](infrastructure/fixtures-and-factories.md) -- Foundry factories and stories
- [infrastructure/testing-guide.md](infrastructure/testing-guide.md) -- PHPUnit + Playwright setup
- [infrastructure/troubleshooting.md](infrastructure/troubleshooting.md) -- Common failure modes and fixes (Docker, DB, Messenger, tests, frontend)
