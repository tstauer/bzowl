# BZOWL Glossary

Domain terms an agent will encounter in code, tickets, and tests. When in doubt,
verify the term against current source — names below are stable, but specific
classes/fields may evolve.

## Project & Ecosystem

| Term | Meaning |
|------|---------|
| **BZOWL** | This project — the league management platform for BZFlag. Successor to the legacy "bz-owl" PHP app still living in `web/` and `Documentation/`. |
| **bz-owl** | The legacy codebase under `web/`. Do **not** modify; do **not** copy patterns from it. See [CONSTRAINTS.md](CONSTRAINTS.md). |
| **BZFlag** | The open-source multiplayer 3D tank game this league is built around. External project. |
| **BZFS** | The BZFlag game server binary. Each game match is hosted on a BZFS instance. |
| **BZBB** | The BZFlag Bulletin Board — the external forum that owns user accounts. BZOWL delegates authentication to BZBB; sessions are established via `src/Integration/BZFlag/Bzbb/BzbbAuthenticator.php`. |
| **BZID** | A user's external identifier in BZBB. Stored on `UserEntity` and used to link a BZOWL account to its BZBB profile. |
| **callsign** | A player's in-game name (their BZFlag handle). Often shown as `username` on `UserEntity`. |

## Gameplay Domain

| Term | Meaning |
|------|---------|
| **Match** | A scheduled or completed game between two teams. See `src/Entity/MatchEntity.php` and [domain/matches.md](domain/matches.md). |
| **Match result** | The reported outcome of a match (score, winner). Drives ELO updates. |
| **ELO** | The rating system used to rank teams — and, per recorded participation, individual players — after matches. Calculation lives in `src/Service/` (search for `Elo`). |
| **Participation** | A user's recorded presence on one team's side of a match (`MatchParticipationEntity`), carrying the player-level ELO ratings. Best effort: participants are optional per result. |
| **Season** | A calendar quarter (Winter, Spring, Summer, Fall) in league time. Computed from the matches, never stored. See [domain/seasons.md](domain/seasons.md). |
| **Standings points** | Points a team earns per official match in a season (`season.points.*`, default win 4, draw 2, loss 1). |
| **Activity score** | One point per 15 minutes of match time, official and fun alike; shared by team activity and the season's most active players (`src/Service/ActivityScore.php`). |
| **League time** | UTC. Match times are entered in it and season boundaries are UTC midnights; pages show times in the viewer's zone. |
| **Team** | A roster of users. Membership, invitations, and ownership are documented in [domain/teams.md](domain/teams.md). |
| **Invitation** | A pending offer to join a team. Lifecycle events live in `src/Event/TeamInvitation*Event.php`; notifications are produced by `src/Subscriber/TeamInvitationNotificationSubscriber.php`. |

## Technical Vocabulary

| Term | Meaning |
|------|---------|
| **Entity** | A Doctrine ORM mapped class under `src/Entity/`, suffixed `*Entity.php`. Public-property style is the current convention (see `MessageEntity`, `TeamEntity`). |
| **Voter** | A Symfony security voter under `src/Security/` that answers "may this user perform action X on subject Y?". See [patterns/add-voter.md](patterns/add-voter.md). |
| **DTO / ViewData** | Read-only data shape passed from a service to a Twig template. Suffixed `*ViewData.php` under `src/Dto/`. |
| **Form Type** | A Symfony form class under `src/Form/Type/` suffixed `*Type.php`. Validation constraints live here, not in services/controllers. |
| **Message / Handler** | An async job (`src/Message/*Message.php`) and its consumer (`src/MessageHandler/*MessageHandler.php`) processed via Symfony Messenger. Messages carry scalar IDs only. |
| **Event / Subscriber** | A domain event (`src/Event/*Event.php`) dispatched from a handler, consumed by a subscriber (`src/Subscriber/*Subscriber.php`). |
| **EntityListener** | A Doctrine lifecycle callback class under `src/EntityListener/`. Currently: `TeamEntityListener`. |
| **Factory** | A Zenstruck Foundry test factory under `src/Factory/`, suffixed `*EntityFactory.php`. Used to build entities in tests/fixtures. |
| **Story** | A Foundry "Story" — a named collection of fixture data under `src/Story/`. Loaded as a scenario in tests or dev fixtures. |
| **Theme** | A SCSS skin selectable by the user. Sources under `assets/styles/themes/`; selection persisted via `src/Subscriber/ThemeSubscriber.php` and `assets/controllers/theme_controller.js`. |
| **Stimulus controller** | A small JS behavior class under `assets/controllers/`, attached to DOM via `data-controller=`. The frontend stack is Asset Mapper + Stimulus + Turbo. |
| **Turbo Frame / Drive** | Hotwire-style progressive enhancement that lets server-rendered Twig pages feel SPA-like. Provided by Symfony UX Turbo. |
| **Permission** | A capability name on `PermissionEnum` (e.g. `allow_team_captain_edit`). Always referenced as `PermissionEnum::TEAM_CAPTAIN_EDIT->value` in `#[IsGranted]`. |
| **Role** | A Symfony security role (e.g. `ROLE_ADMIN`). Coarse-grained; per-object access is enforced by voters, not roles. |
| **Anon permissions** | The whitelist of permissions granted to logged-out visitors. Configured in `config/services.yaml` under `$anonPermissions` and consumed by `AnonVoterTrait`. |
| **Tech debt (BZFlag direct imports)** | Existing places where controllers/services import from `src/Integration/BZFlag/…` directly instead of through an application-owned interface. Documented as legacy in [AGENTS.md](../AGENTS.md). Do not add more. |

## File / Path Markers

| Path | Meaning |
|------|---------|
| `src/` | The modern Symfony application. All new code goes here. |
| `web/` | Legacy bz-owl PHP app. **Read-only for agents.** |
| `Documentation/` | Legacy bz-owl docs (PHP 5.3 era — `INSTALL`, `DEVINFO`, `TODO`). **Not** the project docs. **Read-only for agents.** |
| `docs/` | The active project documentation. This is where agent-facing guidance lives. |
| `CHANGELOG.md` | Active release notes for BZOWL (formerly `Documentation/NEWS`). Keep-a-Changelog format. |
| `migrations/` | Generated Doctrine migrations. Creating or running them is an [escalation trigger](CONSTRAINTS.md#escalation-stop-and-ask-the-user). |
| `translations/messages+intl-icu.en.json` | The translation source. Query with `jq` — never load into context whole. |

## See Also

- [CONSTRAINTS.md](CONSTRAINTS.md) — global rules and prohibitions
- [INDEX.md](INDEX.md) — task routing
- [architecture/directory-map.md](architecture/directory-map.md) — where every file lives
