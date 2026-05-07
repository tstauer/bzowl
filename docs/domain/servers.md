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

## Business rules

- Server names must be unique across the system.
- Each host+port combination must be unique (no duplicate server entries).
- Port defaults to the BZFlag standard port 5154.
- Player counts and port numbers cannot be negative.
- Only admins can add, edit, or delete servers.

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

## See also

- [docs/domain/users.md](users.md) -- server owner is stored as a string, not a user relation
- [docs/domain/matches.md](matches.md) -- matches are played on these servers
- [docs/infrastructure/](../infrastructure/) -- BZFlag protocol integration details
