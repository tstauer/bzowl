# BZOWL Documentation Index

This is the entry point for all documentation. Keep context focused: read the global
constraints first, then only the task-specific files you need.

## Quick Start

Always read:

- [CONSTRAINTS.md](CONSTRAINTS.md) -- Global prohibitions and guardrails

Read these when the task touches placement, dependencies, or project orientation:

- [architecture/directory-map.md](architecture/directory-map.md) -- Where files go
- [architecture/tech-stack.md](architecture/tech-stack.md) -- What technologies are used

## Task Routing

| I need to...                              | Read these files                                                          |
|-------------------------------------------|---------------------------------------------------------------------------|
| Add a new database entity                 | [patterns/add-entity.md](patterns/add-entity.md), [architecture/database-and-migrations.md](architecture/database-and-migrations.md) |
| Add a new page/route                      | [patterns/add-controller-action.md](patterns/add-controller-action.md), [patterns/add-twig-template.md](patterns/add-twig-template.md) |
| Add a form                                | [patterns/add-form-type.md](patterns/add-form-type.md)                    |
| Add authorization rules                   | [patterns/add-voter.md](patterns/add-voter.md), [architecture/security-model.md](architecture/security-model.md) |
| Add a service                             | [patterns/add-service.md](patterns/add-service.md)                        |
| Add a background/async operation          | [patterns/add-async-command.md](patterns/add-async-command.md), [architecture/async-messaging.md](architecture/async-messaging.md) |
| Add a view data DTO                       | [patterns/add-dto.md](patterns/add-dto.md)                                |
| Add frontend interactivity (JS)           | [patterns/add-stimulus-controller.md](patterns/add-stimulus-controller.md), [infrastructure/frontend-stack.md](infrastructure/frontend-stack.md) |
| Add or modify a theme                     | [patterns/add-scss-theme.md](patterns/add-scss-theme.md)                  |
| Write or run tests                        | [patterns/add-test.md](patterns/add-test.md), [infrastructure/testing-guide.md](infrastructure/testing-guide.md) |
| Add a translation string                  | [patterns/add-translation.md](patterns/add-translation.md)                |
| Work on user features                     | [domain/users.md](domain/users.md)                                        |
| Work on team features                     | [domain/teams.md](domain/teams.md)                                        |
| Work on match/ELO features                | [domain/matches.md](domain/matches.md)                                    |
| Work on server features                   | [domain/servers.md](domain/servers.md)                                    |
| Work on the messaging system              | [domain/messaging.md](domain/messaging.md)                                |
| Work on CMS/static pages                  | [domain/static-pages.md](domain/static-pages.md)                          |
| Work with Docker/environment              | [infrastructure/docker-and-environment.md](infrastructure/docker-and-environment.md) |
| Work with BZFlag integration              | [infrastructure/integrations-bzflag.md](infrastructure/integrations-bzflag.md) |
| Add file uploads                          | [infrastructure/file-storage.md](infrastructure/file-storage.md)          |
| Add test data/fixtures                    | [infrastructure/fixtures-and-factories.md](infrastructure/fixtures-and-factories.md) |
| Understand the request flow               | [architecture/request-lifecycle.md](architecture/request-lifecycle.md)      |
| Understand the security system            | [architecture/security-model.md](architecture/security-model.md)           |

## Full File Catalog

### Root
- [CONSTRAINTS.md](CONSTRAINTS.md) -- Global prohibitions and guardrails (read for every task)

### Architecture
- [architecture/tech-stack.md](architecture/tech-stack.md) -- PHP 8.4, Symfony 7.4, Doctrine, and what is NOT used
- [architecture/directory-map.md](architecture/directory-map.md) -- Every directory and its contents
- [architecture/request-lifecycle.md](architecture/request-lifecycle.md) -- HTTP request flow through the stack
- [architecture/security-model.md](architecture/security-model.md) -- Authentication, roles, permissions, voters
- [architecture/database-and-migrations.md](architecture/database-and-migrations.md) -- Doctrine conventions and migration workflow
- [architecture/async-messaging.md](architecture/async-messaging.md) -- Symfony Messenger pattern

### Domain Contexts
- [domain/users.md](domain/users.md) -- UserEntity, profiles, external BZBB auth
- [domain/teams.md](domain/teams.md) -- Teams, invitations, membership lifecycle, ELO
- [domain/matches.md](domain/matches.md) -- Matches, results, ELO rating system
- [domain/servers.md](domain/servers.md) -- BZFlag game server management
- [domain/messaging.md](domain/messaging.md) -- Internal messaging with threading
- [domain/static-pages.md](domain/static-pages.md) -- CMS pages and dynamic routing

### How-To Patterns
- [patterns/add-entity.md](patterns/add-entity.md) -- New Doctrine entity + repository + migration
- [patterns/add-controller-action.md](patterns/add-controller-action.md) -- New route + controller method
- [patterns/add-form-type.md](patterns/add-form-type.md) -- New Symfony form type
- [patterns/add-voter.md](patterns/add-voter.md) -- New security voter
- [patterns/add-service.md](patterns/add-service.md) -- New service class
- [patterns/add-async-command.md](patterns/add-async-command.md) -- New Message + MessageHandler pair
- [patterns/add-dto.md](patterns/add-dto.md) -- New view data DTO
- [patterns/add-twig-template.md](patterns/add-twig-template.md) -- New page or component template
- [patterns/add-stimulus-controller.md](patterns/add-stimulus-controller.md) -- New Stimulus JS controller
- [patterns/add-scss-theme.md](patterns/add-scss-theme.md) -- New UI theme
- [patterns/add-test.md](patterns/add-test.md) -- PHPUnit and Playwright tests
- [patterns/add-translation.md](patterns/add-translation.md) -- New translation key

### Infrastructure
- [infrastructure/docker-and-environment.md](infrastructure/docker-and-environment.md) -- Docker, Makefile, env vars
- [infrastructure/frontend-stack.md](infrastructure/frontend-stack.md) -- Asset Mapper, Stimulus, SCSS, Turbo
- [infrastructure/integrations-bzflag.md](infrastructure/integrations-bzflag.md) -- BZFlag/BZBB external integration
- [infrastructure/file-storage.md](infrastructure/file-storage.md) -- Flysystem avatar uploads
- [infrastructure/fixtures-and-factories.md](infrastructure/fixtures-and-factories.md) -- Foundry factories and stories
- [infrastructure/testing-guide.md](infrastructure/testing-guide.md) -- PHPUnit + Playwright setup
