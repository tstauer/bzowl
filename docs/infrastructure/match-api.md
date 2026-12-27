# Match API for Game Servers: Specification v1

The contract between a game server and the website: how a game server asks which league
teams are about to play, and how it reports a match that was played.

- **Status:** approved by the project owner on 2026-10-10. The website implements it,
  with one part still missing; see [Implementation Status](#implementation-status).
- **Why it is shaped like this:** [intent/match-api.md](../intent/match-api.md)
- **What the game server can deliver:** [match-api-game-server.md](match-api-game-server.md)

## At a Glance

| Step | When | Request | The website |
|---|---|---|---|
| 1. Check the lineup | Before the countdown | `POST /api/v1/matches/lineup` | says which league team stands on each colour, or why the match cannot start. Stores nothing. |
| 2. Report the match | After the match | `POST /api/v1/matches` | stores the match with its ratings. The same report sent twice is stored once. |

Apart from matches, `GET /api/v1/teams` lists the league teams with their players, so that the
game can show the team next to each player. No match needs it.

## Basics

### Transport

- HTTPS. A request that sends something uses the method `POST` with the header
  `Content-Type: application/json`. Its body is one JSON object, in UTF-8.
- The list of teams is read with `GET`, without a body.
- The version of the API stands in the path (`/api/v1/`), and nowhere else. A change that
  would break a plugin gets a new path. Everything else is added as an optional field.

### Authentication

- Every request carries `Authorization: Bearer <token>`.
- Each game server has its own token. A token belongs to exactly one server entry of the
  website.
- A league admin creates the token in the website and hands it to the operator of the game
  server. The website shows it once and keeps only a hash of it. A lost token is replaced
  by a new one; the old one stops working at that moment.
- For a plugin, the token is an opaque text of up to 128 visible ASCII characters. Its
  inner form can change.
- The website does not check which address a request comes from. It stores the sender
  address with every reported match.

### Answers

- Every answer is one JSON object with `"status"`, which is `"ok"` or `"error"`.
- The HTTP status code fits the answer, but the body alone is enough. A game server plugin
  cannot read the status code, and it treats an empty body as "no answer".
- Answers are never cached (`Cache-Control: no-store`). The API starts no session and sets
  no cookie.

### Errors

Every error has the same shape:

```json
{
  "status": "error",
  "code": "validation_failed",
  "message": "The request is not valid.",
  "errors": [
    { "code": "invalid_field", "field": "teams[0].score", "message": "This value should be either positive or zero." }
  ]
}
```

- `code` says what happened. A plugin acts on the code.
- `message` is an English sentence that can be shown in the game.
- `errors` lists the single problems, all of them at once. It is left out when there is
  nothing to list.
- Every entry of `errors`, and of `warnings` in a good answer, has a `code` and a
  `message`. `field`, `color`, `bzid`, and `callsign` are added where they apply.

| `code` | HTTP | Meaning | Send again? |
|---|---|---|---|
| `unauthorized` | 401 | No token, or a token that is not valid | No. The operator needs a new token. |
| `forbidden` | 403 | The token is valid, but may not do this | No |
| `malformed_json` | 400 | The body is not a JSON object | No |
| `validation_failed` | 422 | A field is missing or breaks a rule | No |
| `lineup_rejected` | 422 | The match cannot start with these players | No. Players fix the lineup, then the server asks again. |
| `report_conflict` | 409 | A report with this `id` was stored before, with other content | No |
| `report_in_progress` | 409 | The same report is being stored right now | Yes, a little later |
| `match_deleted` | 410 | The report was stored, and the match was deleted afterwards | No |
| `not_found` | 404 | No such address, or the wrong HTTP method | No |
| `server_error` | 500 | The website failed | Yes |

A game server also sends a request again when it gets no answer, or an answer that is not
JSON.

### What Is Stable

- **Stable:** the paths, the field names, the codes, and the rules on this page. The teams
  in an answer stand in the order of the request.
- **Not stable:** the wording of `message`, the form of the token, and the order of the
  fields inside an object. A plugin must not read meaning from them.
- **Unknown fields are ignored**, in requests and in answers. A newer plugin can send
  more, and a newer website can answer more.

## Check the Lineup

`POST /api/v1/matches/lineup`

Players choose their team colour on the game server. Before the countdown starts, the game
server sends who stands on which colour.

```json
{
  "type": "official",
  "teams": [
    { "color": "red",   "players": [ { "bzid": "800000001", "callsign": "Alice" }, { "bzid": "800000005", "callsign": "Erin" } ] },
    { "color": "green", "players": [ { "bzid": "800000003", "callsign": "Bob" } ] }
  ]
}
```

| Field | Rule |
|---|---|
| `type` | `official` or `fun` |
| `teams` | 2 to 4 sides, each colour once |
| `teams[].color` | `red`, `green`, `blue`, or `purple` |
| `teams[].players` | 1 to 100 players |
| `players[].bzid` | The player's BZID, as text made of digits. Required. |
| `players[].callsign` | The name in the game, up to 64 characters. Optional, only used in messages. |

### Answer

Here Alice and Erin are in different league teams, so red is a plain colour:

```json
{
  "status": "ok",
  "teams": [
    { "color": "red",   "team_id": null, "team_name": null },
    { "color": "green", "team_id": 10,   "team_name": "Maverics" }
  ],
  "rules": { "min_duration_seconds": 900, "max_report_age_seconds": 604800 }
}
```

- A colour is a league team when all its players are members of the same team. Then
  `team_id` and `team_name` name it. In every other case the side is the plain colour, and
  both are `null`.
- A single guest is enough to make a side a plain colour.
- In a fun match, a league team can train against itself. Its sides are plain colours then.
- `rules.min_duration_seconds` is the shortest match the league counts, for official and
  for fun matches. The game server needs it to decide whether a match that ends early is
  reported.
- `rules.max_report_age_seconds` is how long after the end of a match the website still
  takes its report. A game server that could not send a report for longer drops it.
- **The game server announces the sides to all players before the countdown.** The match
  is stored the way it was announced: when it is reported, the website takes `team_id`
  from this answer and does not look again at who is a member of which team.
- **Without an answer,** a game server can start a fun match of plain colours and report it with
  every `team_id` as `null`. It must not start an official match.

### Rejection

The answer is `lineup_rejected`, with one entry per problem:

```json
{
  "status": "error",
  "code": "lineup_rejected",
  "message": "The lineup was rejected.",
  "errors": [
    { "code": "unknown_player", "color": "green", "bzid": "800000009", "callsign": "Mallory", "message": "Mallory has no account on the league website." }
  ]
}
```

| Entry `code` | Meaning | Extra fields |
|---|---|---|
| `unknown_player` | The BZID has no account on the website. This holds on every side, also on a plain colour. | `color`, `bzid`, `callsign` |
| `duplicate_player` | The BZID is listed more than once | `color`, `bzid`, `callsign` |
| `banned_player` | The player is banned from league matches (see [domain/users.md](../domain/users.md#bans)). Holds on every side and in every kind of match. The message names the player, the end in UTC (or "without an end"), and the reason. | `color`, `bzid`, `callsign`, `reason`, `ends_at` (ISO 8601 in UTC, `null` without an end) |
| `same_team` | The match is official, and one league team stands on two colours | `color` |
| `no_league_team` | The match is official, but no side is a league team | none |

A fun match can have any sides, also colour against colour, or two colours of one team.

BZFlag cuts a chat line at 127 bytes (`MessageLen` in `include/global.h`), and a reason can be
500 characters. A game server that shows `message` in the chat has to split it into lines.

## Report a Match

`POST /api/v1/matches`

```json
{
  "id": "6f1c0c1e-2a4b-4c8d-9e0f-1a2b3c4d5e6f",
  "type": "official",
  "started_at": "2026-10-03T18:00:03Z",
  "duration_seconds": 1800,
  "map": "hix",
  "recording": "20261003-1800-official.rec",
  "teams": [
    { "color": "red",   "team_id": null, "score": 3, "players": [ { "bzid": "800000001", "callsign": "Alice" }, { "bzid": "800000005", "callsign": "Erin" } ] },
    { "color": "green", "team_id": 10,   "score": 1, "players": [ { "bzid": "800000003", "callsign": "Bob" } ] }
  ]
}
```

| Field | Rule |
|---|---|
| `id` | A UUID. The game server makes it once, when the match starts, and keeps it for every attempt to report this match. |
| `type` | `official` or `fun` |
| `started_at` | When the match started: RFC 3339 with a time zone, without fractions of a second. The end of the match may lie at most 5 minutes in the future, to allow for clocks that differ, and at most `rules.max_report_age_seconds` in the past (see "A Report That Arrives Late"). |
| `duration_seconds` | The time that was played, without pauses. At least `rules.min_duration_seconds`, at most 14400 (four hours). |
| `map` | Optional. The name of the map, up to 100 characters. The match shows it without a folder and without the ending `.bzw` or `.conf`. Characters outside the Basic Multilingual Plane (emoji, for one) are refused, here and in `recording`. |
| `recording` | Optional. The file name of the recording on the game server, up to 255 characters. Left out when there is none. |
| `teams` | 2 to 4 sides. Each colour once, each league team at most once. |
| `teams[].color` | `red`, `green`, `blue`, or `purple` |
| `teams[].team_id` | The value from the lineup answer: the id of the league team, or `null` for a plain colour. An official match needs at least one league team. |
| `teams[].score` | The side's captures, as the game server counts them. A whole number from 0 to 2147483647. |
| `teams[].players` | 0 to 100 players: who counts as a player of this side by the rule of the game server. Each player once, on one side only. |

### Answer

HTTP 201 when the match was stored now, HTTP 200 when this report was stored before.

```json
{
  "status": "ok",
  "match_id": 4711,
  "duplicate": false,
  "url": "https://league.example/matches/4711/show",
  "teams": [
    { "team_id": null, "team_name": null,       "score": 3, "old_rating": null, "new_rating": null },
    { "team_id": 10,   "team_name": "Maverics", "score": 1, "old_rating": null, "new_rating": null }
  ],
  "warnings": []
}
```

- `teams` stands in the order of the request.
- `old_rating` and `new_rating` are the team ratings before and after the match. They are
  `null` when the match does not change a team rating (see below).
- `warnings` lists what the website left out. The only entry today is `unknown_player`: a
  reported player without an account is not recorded, and the match is stored all the same.
  The entry has `color`, `bzid`, and `callsign`.

### The Same Report Twice

The `id` makes a report safe to send again.

| Case | Answer |
|---|---|
| The report is new | 201, `duplicate: false` |
| The same `id` with the same content was stored before | 200, `duplicate: true`, the same `match_id`, and the `warnings` again |
| The same `id` was stored before, with other content | `report_conflict`. Nothing changes. |
| The same `id` is being stored by another request right now | `report_in_progress`. The server sends the report again later, and then gets the 200. |
| The report was stored, and an admin deleted the match afterwards | `match_deleted`. The match is not created again. |

"The same content" means the fields this page defines. Unknown fields and the order of
the players within a side do not count. The website keeps the receipt of a report for
good, also when its match is deleted.

### A Report That Arrives Late

A game server reports a match right after its last second. The website measures the time
from the end of the match (`started_at` plus `duration_seconds`) to the arrival of the report.

| Age of the match | What the website does |
|---|---|
| Up to one day | Stores it. |
| More than one day | Stores it, and sends a message on the website to every member of its league teams. A report this late is suspicious, and the teams know whether the match was played like that. |
| More than `rules.max_report_age_seconds` (seven days) | Refuses it: `validation_failed`, with an entry for `started_at`. It points to a fault, and it would rewrite a rating history everyone relies on. The teams get a message about this as well, so the match does not vanish without a trace. |

- A report that was stored can be repeated however old it is.
- The teams are only told about a refused report when it is valid otherwise: without its
  teams, the website does not know whom it is about.
- Every refused attempt sends a message. The website does not remember refused reports.

## List the Teams

`GET /api/v1/teams`

```json
{
  "status": "ok",
  "teams": [
    { "team_id": 10, "team_name": "Maverics", "players": [ { "bzid": "800000003" }, { "bzid": "800000004" } ] }
  ]
}
```

- It has every team that is not deactivated, with its members whose account is active and has a
  BZID. A team without such a member is left out.
- It is only for showing names. Which team stands on a colour is up to the
  [lineup](#check-the-lineup), so an old list spoils no match.
- The game wants the text at the moment a player joins, too early to ask about one player. So a
  game server reads the whole list when it starts, and again every few minutes.

## What the Website Does With a Report

- It stores the match like a match a referee entered. The user who entered it is the
  technical user "Match API". Nobody approves the match.
- **Team rating:** only for an official match between exactly two league teams. The change
  grows and shrinks with the duration, like for every match.
- **Player rating:** for every official match with two sides, also a colour against a team.
  Against a colour it needs a recorded player on both sides.
- **Season standings:** only official matches in which every side is a league team count.
- **Fun matches** change no rating. They count for the players' activity.
- It keeps a receipt: the `id` of the report, the server that sent it, the sender address,
  the map, and the recording. The match page shows the server, the map, and the name of the recording.
- A referee can edit or delete the match afterwards, its server and map included. The ratings of all later matches are
  then worked out again.

## The Log

In production, the match API has a log of its own: `var/log/prod.match_api-<date>.log`, one file a
day with one JSON object per line. The last 30 files are kept. Look there when a server says that
its match is missing:

| Entry | Level |
|---|---|
| `Match … reported by game server …` | `INFO` |
| `Game server … refused at …`: a lineup or a report, with every reason in `errors` | `NOTICE` |
| `Match API request refused`: no token, or a wrong one, with the address of the sender | `NOTICE` |
| `… refused: the match ended more than … ago` | `WARNING` |
| `The token of game server … was used by a server that calls itself …`: only with the [format from before](match-api-v0.md) | `WARNING` |

A token is never in it. Failures of the website itself are in `var/log/prod.errors-<date>.log`. The
settings are in `config/packages/monolog.yaml` (channel `match_api`).

## Implementation Status

Nothing here is released yet, and the migration `migrations/Version20261010200000.php`
has not been run on any database with real data.

| Part | State in the repository |
|---|---|
| Token per server, hashed (`src/Entity/ServerApiTokenEntity.php`, `src/Security/ServerTokenAuthenticator.php`) | Built and tested |
| Firewall for `/api/` without session (`config/packages/security.yaml`), JSON for every error (`src/Subscriber/MatchApiSubscriber.php`) | Built and tested |
| Check the lineup, with plain colours and `rules` (`src/Service/MatchLineupService.php`) | Built and tested |
| The rules for a report (`src/Service/MatchApiRequestParser.php`), league rules with the limits for its age (`src/Service/MatchApiRules.php`) | Built and tested |
| Messages to the teams about a late and about a refused report (`src/Subscriber/MatchReportNotificationSubscriber.php`) | Built and tested |
| Storing a side without a league team, and rating the players of a colour against a team ([domain/matches.md](../domain/matches.md#business-rules), "Sides without a team") | Built and tested |
| List of the teams (`src/Service/MatchApiTeams.php`) | Built and tested |
| Storing a report, repeats included, with map, recording, and sender address (`src/Service/MatchReportService.php`, `src/Entity/MatchReportEntity.php`) | Built and tested |
| Showing the server, the map, and the recording on the match page, and correcting the server and the map in the match form (`src/Form/Type/MatchMapType.php`) | Built and tested |
| Reports in the format from before this API, off by default ([match-api-v0.md](match-api-v0.md)) | Built and tested |
| The plugin for the game server ([gameserver/leagueMatches](../../gameserver/leagueMatches/README.md)) | Built and tested, also on a real BZFlag 2.4 server against this website. Not yet in use on a server of a league. |
| **Creating a token in the website** | **Missing.** Only the console command `app:server:token` exists (`src/Command/ServerTokenCommand.php`). The page for league admins needs a design first. |

The example requests and answers in `tests/fixtures/match-api/` are checked by the tests of the
website and by the tests of the plugin. Whoever changes one side breaks the tests of the other.

One answer of the code is not in the table of codes above: an HTTP error that no rule of
this page covers gets the code `bad_request`. Whether that code joins the contract is open.

## See Also

- [intent/match-api.md](../intent/match-api.md) -- the reasons behind every rule on this page
- [match-api-v0.md](match-api-v0.md) -- the format of the plugin from before this API
- [match-api-game-server.md](match-api-game-server.md) -- where a game server gets each field from
- [domain/matches.md](../domain/matches.md) -- matches, results, and ratings
- [domain/servers.md](../domain/servers.md) -- game servers
- [architecture/security-model.md](../architecture/security-model.md) -- authentication of people
