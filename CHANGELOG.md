# Changelog

All notable changes to BZOWL are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

When cutting a release, rename `[Unreleased]` below to the version and date
(e.g. `## [2.0.0] - 2026-MM-DD`) and start a fresh `## [Unreleased]` section above it.

## [Unreleased]

Major version bump: BZOWL 2.0 is a complete reimplementation of the bz-owl 1.x
codebase on a modern stack. The legacy PHP 5.3 / Smarty / custom-CMS code remains
read-only under `web/` during the transition.

### Added
- Per-object authorization via Symfony security voters (`src/Security/`).
- Async processing via Symfony Messenger with the Doctrine transport
  (`src/Message/`, `src/MessageHandler/`).
- Domain events and subscribers for the team-invitation lifecycle
  (`src/Event/`, `src/Subscriber/`).
- Asset Mapper + Stimulus + Turbo frontend pipeline (no Webpack, no npm for the
  application itself; npm is used only for Playwright in its own container).
- Flysystem-backed file storage for user and team avatars
  (`config/packages/flysystem.yaml`).
- Content Security Policy enforcement via Nelmio Security Bundle.
- PHPUnit + Playwright test coverage and Zenstruck Foundry fixtures
  (`src/Factory/`, `src/Story/`, `tests/`).
- Docker-based local development setup driven by `make` targets and
  `docker compose`.
- Project documentation aimed at AI coding agents under `docs/`
  (see `AGENTS.md`, `docs/INDEX.md`, `docs/CONSTRAINTS.md`,
  `docs/GLOSSARY.md`).
- Internal messaging system with threading (`src/Entity/MessageEntity.php`,
  `src/Service/MessageService.php`).
- Static-page CMS with dynamic routing (`src/Entity/StaticPagesEntity.php`).

### Changed
- Reimplemented the entire application on **PHP 8.4** and **Symfony 7.4**,
  with `declare(strict_types=1);` enforced in every file.
- Replaced the custom add-on framework with standard Symfony controllers,
  services, and form types.
- Replaced **Smarty 3** templates with **Twig 3** (`templates/`).
- Replaced raw **PDO** plus the custom DB class with **Doctrine ORM 3** and
  attribute-mapped entities. All tables use the `bzowl_` prefix.
- Replaced the custom `loginSystem` add-on with BZBB-delegated session
  authentication (`src/Integration/BZFlag/Bzbb/`). No more local password
  storage.
- Ported the ELO rating algorithm from the legacy system into
  `src/Service/EloCalculator.php`, consumed by `src/Service/MatchService.php`.
- Centralised permission management on `PermissionEnum`, replacing the
  legacy string-based permission flags.

### Removed
- SVN, `register_globals` / `magic_quotes_gpc` assumptions, Smarty, and the
  add-on loader. See `Documentation/INSTALL` and `Documentation/DEVINFO` for
  the legacy installation/development model — they no longer apply.

### Security
- Sessions are established only via BZBB; no tokens, no JWT, no API surface.
- Admins explicitly cannot read other users' private messages
  (`src/Security/MessageVoter.php`).
- All responses are constrained by CSP headers; inline `style=` and inline
  `<script>` are disallowed.

---

## Legacy (bz-owl 1.x, ≤ 2014)

Release notes from the original **bz-owl** project. Preserved verbatim for
historical context — these refer to the legacy PHP 5.3 / Smarty / SVN codebase
under `web/`. Names such as `loginSystem`, `pageSystem`, `pathLoaderSystem`,
and `teamSystem` refer to legacy add-ons, not the 2.x architecture.

### 1.4 (2014-04-02)
- `/web/index.php` now calls a new add-on called `pathLoaderSystem`
- `pathLoaderSystem` add-on uses modules that can flag a user as banned
- improved `loginSystem` logic and its local login module now logs invalid
  attempts (5 invalid attempts within 1 day disable login ability for 1 day,
  beginning with oldest invalid attempt during the day)
- local login module of `loginSystem` can now set special permissions
- logout now works with new `logoutSystem` add-on
- match rss now built by `matchServicesRSSSystem`
- renamed `players*` classes to `users*`
- updated smarty engine
- team page is now handled by new `teamSystem` add-on
- classes have been enhanced to follow the MVC scheme

### 1.3.2 (2011-07-25)
- `loginSystem` add-on sets user join date properly now

### 1.3.1 (2011-07-23)
- fixed account activation query
- `pageSystem` add-on can now add new pages

### 1.3 (2011-07-22)
- Replaced login add-on with an entirely new `loginSystem` that provides a
  better framework
- fixed a bug that did not reset a user's teamid upon deletion of a team
- New `pageSystem` add-on to control which page is shown without directly
  editing db

### 1.2.1 (2011-06-23)
- Minor theme changes
- show unfinished themes by config option
- updated db structure to avoid periods in table names
- Partial reimplementation of Teams page by a new `teamSystem` add-on

### 1.2 (2011-05-13)
- overall code re-organisation, concentrating on readability
- several database structure changes to fit new add-on system
- rename player to user at new code
- new login add-on (in progress)
- new maintenance add-on (partially done)
- fix some markup problems
- serve xhtml using MIME type `application/xhtml+xml` on production environment
- implement database update script
- db class error reporting with fallback to text file
- add example `teamStats` add-on
- downgrade `web/CMS/announcements` to keep compatibility with ducati code
- implement new pm system as add-on
- implement new static page editor as add-on
- implement new news system as add-on
- drop Login, News, Rules, FAQ, Links, Contact and Bans folders
- add 6x7 prototype theme (partially done)
- add example `.htaccess` file to use with new add-on loader
- implement add-on loader script, using new lookup table in db
- switch to smarty template engine
- rename `web/styles` to `web/themes`

### 1.1 (2011-02-25)
- display of private messages using new code, otherwise use old code
- drop `web/CMS/navi.inc` and replace it by the new `Layout.php` and the
  templates
- add `php.template` in styles dir and per theme for old world pages
- new code does no longer use `web/CMS/siteinfo.hp`
- add `web/CMS/classes` to be used by new `web/CMS/site.php`
- new site config settings using `settings.php`
- new code uses integrated template library
- new code uses PDO

### 1.0 (2010-10-06)
- initial stable release
