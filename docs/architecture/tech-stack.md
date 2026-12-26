# Tech Stack

Versions and dependencies for the BZOWL league management platform.

## Runtime

| Component       | Version       | Notes                                              |
|-----------------|---------------|----------------------------------------------------|
| PHP             | 8.4+          | `declare(strict_types=1)` enforced in every file   |
| Symfony         | 8.1.*         | Full-stack framework, server-rendered with Twig     |
| Doctrine ORM    | 3.6.2+        | Entity mapping via attributes                      |
| Doctrine DBAL   | 3 or 4        | Database abstraction layer                         |
| MySQL           | 8.0           | Primary database engine                            |

### Database Configuration

The project uses **MySQL 8.0** as its database engine. The Doctrine configuration in `config/packages/doctrine.yaml` handles the connection.

All tables use the `bzowl_` prefix.

## Frontend

| Component                    | Version  | Notes                                    |
|------------------------------|----------|------------------------------------------|
| Twig                         | 3+       | With `intl-extra` for internationalization |
| Symfony UX Stimulus Bundle   | 2.32+    | Stimulus controllers in `assets/controllers/` |
| Symfony UX Turbo             | 2.32+    | Turbo Drive and Turbo Frames             |
| Symfony UX Icons             | 2.32+    | Icon rendering                           |
| Asset Mapper                 | --       | Configured in `config/packages/asset_mapper.yaml` |
| SCSS                         | --       | Via `symfonycasts/sass-bundle`, compiled through Asset Mapper |

Asset Mapper handles all frontend assets. Stimulus controllers live in `assets/controllers/`. SCSS source files are organized under `assets/styles/` with subdirectories for base, components, pages, themes, and utilities.

## Backend Libraries

| Library                     | Version  | Purpose                                  |
|-----------------------------|----------|------------------------------------------|
| Flysystem Bundle            | 3.7+     | File storage abstraction (avatars, uploads) |
| Nelmio Security Bundle      | 3.8+     | CSP headers, content security policy enforcement |
| Symfony Messenger           | --       | Async message processing (Doctrine transport) |
| Parsedown                   | 1.8+     | Markdown-to-HTML rendering               |
| Symfony Mailer              | --       | Email sending                            |
| Symfony Notifier            | --       | Notification dispatching                 |

## Testing

| Tool                 | Version       | Purpose                                     |
|----------------------|---------------|---------------------------------------------|
| PHPUnit              | 12.5+ or 13.0.5+ | Unit and integration tests                |
| Zenstruck Foundry    | 2.9+          | Test fixtures and factories (`src/Factory/`) |
| Playwright           | --            | E2E browser tests (`tests/e2e/`), runs in Docker |
| PHPStan              | 2.4+          | Static analysis of `src/` and `tests/` at level 5, with the Symfony, Doctrine, and PHPUnit extensions (2.1+) |

## Configuration Files

| File                                        | Purpose                           |
|---------------------------------------------|-----------------------------------|
| `config/packages/doctrine.yaml`             | ORM and DBAL configuration        |
| `config/packages/security.yaml`             | Authentication and authorization  |
| `config/packages/messenger.yaml`            | Async message transport           |
| `config/packages/nelmio_security.yaml`      | CSP and security headers          |
| `config/packages/asset_mapper.yaml`         | Asset pipeline                    |
| `config/packages/symfonycasts_sass.yaml`    | SCSS compilation                  |
| `config/packages/flysystem.yaml`            | File storage                      |
| `config/packages/zenstruck_foundry.yaml`    | Test factory configuration        |
| `config/services.yaml`                      | DI container, permissions, roles  |
| `phpstan.dist.neon`                         | Static analysis: level, paths, extensions |

## What Is NOT Used

These technologies are explicitly excluded from the project:

- **No Webpack / Encore** -- Asset Mapper handles all frontend assets.
- **No API Platform** -- No REST or GraphQL API. The app is fully server-rendered with Twig.
- **No Node.js for backend** -- Node.js is only installed for Playwright E2E tests in Docker.
- **No EasyAdmin** -- Admin features are built with standard controllers and templates.
- **No Lexik JWT** -- No token-based authentication. Sessions are used via BZFlag forum (BZBB) authentication.

## See Also

- [docs/CONSTRAINTS.md](../CONSTRAINTS.md) -- project rules and prohibitions
- [docs/architecture/directory-map.md](directory-map.md) -- where code lives
