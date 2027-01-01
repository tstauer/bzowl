# Servers Domain

## Overview

The servers domain tracks BZFlag game servers available to the league. Server entries store
connection details and live player counts. The system integrates with the BZFlag protocol
to query server status via TCP.

## Key entities

### ServerEntity (`src/Entity/ServerEntity.php`, table: `bzowl_server`)

| Field            | Type / Mapping                         | Notes                                       |
|------------------|----------------------------------------|---------------------------------------------|
| id               | int, auto-generated, private(set)      | Primary key                                 |
| name             | string(100), unique                    | Server display name                         |
| owner            | string(180)                            | Server operator name (plain string)         |
| host             | ASCII string(255)                      | Hostname or IP (RFC 1035 limit)             |
| port             | int, default 5154                      | BZFlag standard port; unsigned              |
| currentPlayers   | int, default 0                         | Live player count; unsigned                 |
| lastPlayerUpdate | DateTimeImmutable, nullable            | Timestamp of last player count refresh      |

**Constraints**:
- `UniqueEntity` on `name`.
- `UniqueEntity` on `(host, port)` combination.
- `ORM\UniqueConstraint` on `(host, port)` at the database level.

**PHP 8.4 property hooks** are used for validation:
- `port` setter throws `InvalidArgumentException` if value < 0.
- `currentPlayers` setter throws `InvalidArgumentException` if value < 0.

Symfony `Assert` constraints (`PositiveOrZero`, `Length`) provide form-level validation.

The entity provides a `toArray()` method for serialization.

### ServerApiTokenEntity (`src/Entity/ServerApiTokenEntity.php`, table: `bzowl_server_api_token`)

The token a game server sends to the match API
([infrastructure/match-api.md](../infrastructure/match-api.md)).

| Field     | Type / Mapping                       | Notes                                          |
|-----------|--------------------------------------|------------------------------------------------|
| server    | OneToOne -> ServerEntity, unique     | One token per server; deleted with its server  |
| tokenHash | ASCII string(64), unique             | SHA-256 of the token; the token is not stored  |
| createdAt | DateTimeImmutable, UTC instant       |                                                |

A table of its own, not a column on the server: the server forms and lists never load it,
so a token cannot leak through them. `src/Service/ServerApiTokenService.php` issues,
checks, and revokes tokens. Issuing a new token replaces the old one.

Each operator gets their own token, so an admin can lock out exactly one of them, for
example after a disagreement or when an operator leaves the league.

## Business rules

- Server names must be unique across the system.
- Each host+port combination must be unique (no duplicate server entries).
- Port defaults to the BZFlag standard port 5154.
- Player counts and port numbers cannot be negative.
- `lastPlayerUpdate` is the time of the server's last answer: a query that fails or gets
  no answer leaves it as it was, so its age tells a silent server. It is empty for a new
  server and after a changed address: "no answer yet" (`OnlineNowServersTest`).
- A server is asked at most every 5 minutes, when a page needs it (`ServerListService`). One
  that gave no answer waits that long too (remembered in the app cache): while it is down,
  each question can hold the page for up to 5 seconds. A changed address is asked at once.
- Only admins can add, edit, or delete servers.
- Matches name the server they were played on ([matches.md](matches.md)). Deleting a server leaves
  them without one, and the page that asks first says so.
- The tracker watches only the league's own game servers, so every server in it is trusted;
  there is no per-server switch (the project owner, 2026-12-11). Each answer stores the
  players' callsigns (`ServerEntity::$currentCallsigns`), and "Online now" matches a callsign
  to the account of the same name, as the server reports it. A game server can check its
  players' names (registered callsigns, global login), but it need not, and the website
  does not ask whether it did; so on a server that lets anyone play under any name, someone
  using a league player's callsign shows as that player.
  The add and edit forms say which servers belong here
  (`server.message.league_only`). The match API is different: it links players by BZID
  ([match-api.md](../infrastructure/match-api.md)). Unsafe if a tracked server is not the
  league's own, or if these names ever change data
  (activity, ratings, matches).
- A token is shown once, when it is issued. Today that is the console command
  `app:server:token <id or name>` (`src/Command/ServerTokenCommand.php`); `--revoke` takes
  the token away. For a league that moves here, `--prepare` makes a token before the website
  knows the server, and `--hash` enters it afterwards
  ([match-api-v0.md](../infrastructure/match-api-v0.md#before-a-move)). A page for league admins
  is planned.

## Service layer

### ServerListService (`src/Service/ServerListService.php`)

- `getStats()` -- retrieves server list with current status for display

### BZFlag protocol integration

`src/Integration/BZFlag/Bzfutils.php` handles TCP queries to live BZFlag servers to retrieve
player counts and server status. This data populates `currentPlayers` and `lastPlayerUpdate`.

## Controller routes

### ServerController (`src/Controller/ServerController.php`)

| Route name             | Method   | Path                   | Permission     |
|------------------------|----------|------------------------|----------------|
| app_server_list        | GET      | /servers               | SERVER_VIEW    |
| app_server_list_add    | GET/POST | /servers/add           | SERVER_ADD     |
| app_server_list_edit   | GET/POST | /servers/{id}/edit     | SERVER_EDIT    |
| app_server_list_delete | GET/POST | /servers/{id}/delete   | SERVER_DELETE  |

The edit action clears `lastPlayerUpdate` to force a fresh query on next update cycle.

## Voter rules

Server permissions are checked directly via `#[IsGranted]` attributes on controller actions
without a dedicated voter. The permissions used are:

- **SERVER_VIEW** (`allow_server_view`): required to see the server list.
- **SERVER_ADD** (`allow_server_add`): admin-only, required to add new servers.
- **SERVER_EDIT** (`allow_server_edit`): admin-only, required to modify server entries.
- **SERVER_DELETE** (`allow_server_delete`): admin-only, required to remove servers.

These are permission-string-based checks; there is no subject-based voter for servers.

## Related files

- `src/Entity/ServerEntity.php`
- `src/Service/ServerListService.php`
- `src/Controller/ServerController.php`
- `src/Integration/BZFlag/Bzfutils.php`
- `src/Enum/PermissionEnum.php` (SERVER_VIEW, SERVER_ADD, SERVER_EDIT, SERVER_DELETE)
- `src/Repository/ServerRepository.php`
- `src/Form/Type/ServerEditType.php`
- `src/Form/Type/ServerDeleteType.php`
- `src/Entity/ServerApiTokenEntity.php`
- `src/Service/ServerApiTokenService.php`
- `src/Command/ServerTokenCommand.php`

## See also

- [docs/domain/users.md](users.md) -- server owner is stored as a string, not a user relation
- [docs/domain/matches.md](matches.md) -- matches are played on these servers
- [docs/infrastructure/](../infrastructure/) -- BZFlag protocol integration details
