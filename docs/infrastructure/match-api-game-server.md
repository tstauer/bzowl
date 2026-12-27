# Match API: What the Game Server Can Deliver

The second step after the specification: for every field and every rule of the
[specification](match-api.md), where a BZFlag game server (BZFS) gets it from, and what a
plugin has to do itself. It was the basis for the plugin in
[gameserver/leagueMatches](../../gameserver/leagueMatches/README.md), which was built on
2026-12-26. What was decided for it stands [at the end](#decisions-for-the-plugin).

- **Checked against:** the source of BZFS, branch 2.4, plugin API version 26, on
  2026-10-10. A statement marked "read in the source" was looked up there. "Tested"
  marks what was tried on a running server on 2026-12-26.
- **Source files:**
  [bzfsAPI.h](https://github.com/BZFlag-Dev/bzflag/blob/2.4/include/bzfsAPI.h) (the plugin
  API), [bzfsAPI.cxx](https://github.com/BZFlag-Dev/bzflag/blob/2.4/src/bzfs/bzfsAPI.cxx),
  [bzfs.cxx](https://github.com/BZFlag-Dev/bzflag/blob/2.4/src/bzfs/bzfs.cxx), and
  [commands.cxx](https://github.com/BZFlag-Dev/bzflag/blob/2.4/src/bzfs/commands.cxx).

## Result

An unchanged BZFS 2.4 with one plugin can deliver everything the specification asks for.
No field is out of reach.

The game server does **not** bring five things. The plugin has to:

1. write and read JSON,
2. make the `id` of a report (a UUID),
3. keep a report that was not answered, and send it again, also after a restart,
4. count the captures itself, because the server's own counter can be reset during a match,
5. measure how long each player played, for the minimum play time.

Two limits come from how BZFS sends HTTP requests. The specification already allows for
both: a plugin never sees the HTTP status code, and requests are sent one after the other.

## The Fields of the Specification

### Check the Lineup

| Field | Where it comes from | State |
|---|---|---|
| `type` | The command the player typed. BZFS has no "official" or "fun" match; it only has `/countdown` and `/gameover`. The plugin adds its own commands. | The plugin does it |
| `teams[].color` | `team` of the player record (`bz_BasePlayerRecord`): red, green, blue, or purple. Rogues, the rabbit, the hunter, and observers are other values and are no side. | Available |
| `players[].bzid` | `bzID` of the player record. It is only filled for a player who logged in globally; `verified` and `globalUser` say so. | Available, with a gap: a player without a global login has no BZID |
| `players[].callsign` | `callsign` of the player record. Read in the source: at most 31 characters, printable ASCII only, no quotes. It is always valid UTF-8. | Available |
| Who is on the server | `bz_getPlayerIndexList()` and `bz_getPlayerByIndex()` at the moment of the command, then `bz_ePlayerJoinEvent` and `bz_ePlayerPartEvent`. | Available |
| Answer: `team_id`, `team_name`, `rules` | The JSON answer of the website. | The plugin has to read JSON |

The request is sent in the background (see [Transport](#transport)). So the command cannot
wait for the answer: the plugin sends the lineup, and starts the countdown when the answer
arrives. Players can join or leave in between.

The specification asks the game server to announce the sides to all players before the
countdown. `bz_sendTextMessage()` to all players does that.

### Report a Match

| Field | Where it comes from | State |
|---|---|---|
| `id` | Nothing in BZFS makes a UUID. BZFS is built with C++11, so the plugin can use the random numbers of the standard library. | The plugin does it |
| `started_at` | `bz_getUTCtime()` when `bz_eGameStartEvent` arrives. | Available |
| `duration_seconds` | A match that runs to its end: the time limit, which `bz_eGameEndEvent` carries as `duration`. A match that ends early: the limit minus `bz_getCountdownRemaining()`. Read in the source: pauses are not counted, the server moves the start time forward by every pause. | Available, with a catch (see [Ending Early](#ending-early)) |
| `map` | BZFS has no name for a map. `bz_eGetWorldEvent` gives the path of the world file, each time a map is loaded; plugins are loaded before the world, so a plugin sees it. | The file name, or a setting of the plugin |
| `recording` | `bz_startRecBuf()`, `bz_saveRecBuf(name, seconds)`, and `bz_stopRecBuf()`. The plugin chooses the file name. | Available. `bz_startRecBuf()` answers `false` when recording could not start or was already running; then the field is left out. |
| `teams[].team_id` | The lineup answer. | The plugin keeps it for the match |
| `teams[].score` | The server's count of wins per team. See [Captures](#captures). | Available, but the plugin has to count along |
| `teams[].players` | Join and part events during the match, plus the minimum play time. See [Who Played](#who-played). | The plugin does it |

## Captures

Read in the source, for a game of capture the flag:

- A player captures an enemy flag: the player's team gets one win, the flag's team one loss.
- A player captures the own team's flag: the own team gets one loss. Nobody gets a win.
- The score BZFS shows for a team is wins minus losses.

The specification wants the captures, so the number is the team's **wins**.

The server's counter cannot simply be read at the end, for two reasons:

1. BZFS sets a team's wins and losses to 0 when the first player joins a team that was
   empty. A team that leaves and comes back during a match starts at 0 again. No event is
   sent for this.
2. At the start of a match BZFS resets all teams and sends `bz_eTeamScoreChanged` for it.
   Both events of a team say "wins", also the one for the losses.

So the plugin counts itself: every `bz_eTeamScoreChanged` for wins where the new value is
the old value plus one is a capture. It ignores every other change. The number is then
exactly what BZFS counted, and it survives an empty team.

In the free-for-all game types the same counter counts kills. A league match is capture
the flag; the plugin should refuse to start a match on another game type.

## Who Played

- A player record has the colour. BZFS 2.4 has no call for a plugin to move a player to
  another team, and a player changes colour only by leaving and joining again. So join and
  part events are enough to know who stood on which colour, and when.
- For the minimum play time the plugin needs a clock per player: `bz_getCurrentTime()` at
  join, part, pause, and resume. `bz_ePlayerSpawnEvent` and `bz_ePlayerDieEvent` tell
  whether a player really played or only stood on the list.
- The specification allows each player once, on one side. A player who changed sides has
  to be put on one of them by the plugin, for example the one with the longer play time.
- A player without a BZID cannot be reported, and cannot be in a lineup. The plugin has to
  keep such players off the team colours during a match, or refuse to start. Tested:
  `bz_eGetAutoTeamEvent` can send them to the observers. The BZID is known by then.

## Commands and the Course of a Match

| Step | In BZFS | Notes |
|---|---|---|
| Own commands | `bz_registerCustomSlashCommand()` | Read in the source: a command of a plugin wins over a built-in one of the same name. A plugin can take over `/countdown` and `/gameover`, so nobody starts or ends a match behind its back. |
| Start | `bz_startCountdown(delay, limit, playerID)` | Sets the time limit and counts down. |
| Match begins | `bz_eGameStartEvent` | BZFS resets the scores of teams and players right before. |
| Pause | `bz_pauseCountdown()`, `bz_resumeCountdown()`, `bz_eGamePauseEvent`, `bz_eGameResumeEvent` | |
| End by time | `bz_eGameEndEvent`, with `gameOver` false | |
| End early | `bz_gameOver()`, which sends `bz_eGameEndEvent` with `gameOver` true | See below |
| Cancel during the countdown | `bz_cancelCountdown()` | Sends no event. The plugin knows it, because it called it. |

### Ending Early

Read in the source: `bz_gameOver()` switches the countdown off before it sends
`bz_eGameEndEvent`. In that event `bz_getCountdownRemaining()` already answers -1.

Two commands end a match early, and that is decided:

- `/cancel` throws the match away. Nothing is reported, whenever it is typed.
- `/finish` ends the match and reports it, with the time that was played. Before the
  minimum duration is reached, the plugin refuses the command, tells the player how long
  it still takes, and the match goes on.

So for `/finish` the plugin reads the remaining time first and compares the played time
with `rules.min_duration_seconds`. Only then does it call `bz_gameOver()`. The website
refuses a shorter report in any case.

### What the Server Needs

- **Started with `-timemanual`.** Read in the source: without it BZFS starts the clock by
  itself when the first player joins, and `bz_gameOver()` does not switch the countdown
  off. `bz_isTimeManualStart()` lets the plugin check this when it is loaded.
- **Global login.** Only then players have a BZID.
- **A directory for recordings**, when recordings are wanted (`-recdir`).

BZFS ships a plugin that records every timed match under its own file names. Whether it
gets in the way when both are loaded was not tested. Read in the source: BZFS has one
recording at a time, so only one of them gets it.

## Transport

A plugin sends a request with
`bz_addURLJob(url, handler, token, postData, headers)`. Read in the source:

| Property | What BZFS does | What follows |
|---|---|---|
| Method | POST when a body is given | Fits |
| Headers | A list of header lines, added to the request | `Content-Type` and `Authorization` can be set. BZFS keeps a pointer to the list and does not copy it: the plugin has to keep the list alive until the request is done. |
| Answer | The handler gets the body (`URLDone`) | The plugin has to read JSON |
| HTTP status code | Not given to the plugin | The specification puts `status` into every body |
| Empty body | Counts as an error (`URLError`) | The website never answers with an empty body |
| No answer | `URLTimeout` after 60 seconds | The plugin sends the report again, with the same `id` |
| Several requests | One at a time, in the order they were added | A slow request holds up the next one |
| Redirects | Not followed | The configured address has to be the final one |
| HTTPS | Done by the curl library the server was built with | To be tested on the operators' systems |
| Removing a request | `bz_removeURLJob()` on the running request takes one request too many off the list. Read in the source: with only one on it, the server crashes. | The plugin puts an empty request right behind each of its own. Added only when it is unloaded, it would stand behind the requests of other plugins, and one of those would go. |
| Waiting requests | Kept in memory only | They are lost when the server stops. The plugin has to keep a report on disk until the website answered "ok". |

BZFS has no JSON library, also not in the helpers that come with the plugins. The helpers
do have a reader for configuration files (`PluginConfig`), which fits for the address of
the website and the path of the token file.

## Decisions for the Plugin

Approved by the project owner on 2026-12-26 with the plan for the plugin, as recommended.

| Question | Decision | Reason |
|---|---|---|
| Where does the code live? | In this repository, in `gameserver/leagueMatches` | It is tested with the same examples as the website (`tests/fixtures/match-api/`). |
| How is it tested without a game? | The rules of a match know nothing about BZFlag (`core/`). `make test-plugin` tests them; `make trial-plugin` plays matches on a real server. | Most mistakes show in seconds, without a server |
| Libraries | One file each, delivered with the plugin: JSON for Modern C++, and doctest for the tests | Operators install nothing |
| Reports without an answer | In a directory of the operator, one file each. Sent again after 30 seconds, then ever longer up to 10 minutes, and after a restart. | A match must not get lost |
| Minimum play time | 5 minutes, on the colour the player was on longer | As with the plugin in use, for official matches |
| Joining during a match | Allowed with a BZID. The side keeps its team. | A player who drops out can be replaced |
| No global login | Only watching while a match is on | They cannot be reported |
| Who may use the commands? | Players with a global login and the permission `spawn` | As with the plugin in use |
| Commands to start | `/official` (or `/offi`) and `/fm` | As with the plugin in use |
| `map` | A setting, else the name of the world file. Shortened to what the website takes. More [below](#more-than-one-map). | A match must not get lost over a name |
| Name of a recording | Start in UTC, kind of match, and sides | As with the plugin in use |
| Other game types | The plugin does not work there and says so in the log | Elsewhere the counter counts kills, not captures |

These followed from the review on 2026-12-27. They apply rules that were decided before; the project
owner has not discussed them one by one:

| Case | What the plugin does | Reason |
|---|---|---|
| All players leave, or the server stops, after the minimum duration | Reports the time that was played | A match counts from the minimum on. Only `/cancel` throws one away. |
| A side is empty before the start | Stops the countdown | Nobody plays against nobody |
| Somebody joins a side during the countdown whom the website was not asked about | Stops the countdown. A player who comes back to their side does not, and nobody does in a fun match that started without the website. | A side could swap all its players and still play for the team that was announced |
| The website does not let the server in | Sends the report again every ten minutes | The mistake may be on the website, where nobody can start the game server again |
| An observer types `/pause` or `/resume` | Allowed | As with the plugin in use, for example for a referee |
| A score limit ends the game (`-mts`, `-mps`) | Ends the match when its time is over | BZFS sets the game to over and sends no event. Read in the source, and tested. |
| A captured side | Counts as dead until each player is back | BZFS sends no event for these deaths |
| The time limit is above four hours | The match does not start | The website would refuse the report |

What is different from the plugin in use stands in
[the guide for operators](../../gameserver/leagueMatches/README.md#if-you-had-the-league-plugin-from-before).

**Team names next to the players,** as with the plugin in use. Decided on 2026-12-27:

| Rule | Reason |
|---|---|
| The plugin reads the [list of the teams](match-api.md#list-the-teams) at the start and every five minutes. | BZFS fixes the text (the "motto") when somebody joins (`bz_eGetPlayerMotto`). An answer about one player would come too late. |
| Without an answer, the names stay as they were. | A name that is a little old is better than none |
| Somebody without a team has no text, not their own one. | As with the plugin in use. Nobody can pass as a member of a team. |
| A new team name shows after joining again. | BZFS cannot change the text of somebody who is there |
| `TEAM_NAMES = off` switches it off. | The plugin in use has such a setting, too |

**When the website does not answer** before a match. Decided on 2026-12-27; the reasons for the
league are in [intent/match-api.md](../intent/match-api.md):

| Rule | Reason |
|---|---|
| The plugin waits for 15 seconds, then it goes on without the website. An answer after that is ignored. | BZFS waits for a minute, and a request that hangs before this one adds to it. |
| A fun match starts as colour against colour. | The plugin does not know the teams for sure. |
| An official match does not start. The plugin names `/fm`, but never changes the kind itself. | Players choose what they play. |
| The minimum duration and the maximum age of a report are those the website said last, else 15 minutes and seven days. | They come with the answer that is missing. |
| A refusal, for example of the token, is an answer: nothing starts. | An operator or an admin has to act. |

**A server for practice** (`MATCH_REPORTS = off`), as with the plugin in use. Decided on 2026-12-27:

| Rule | Reason |
|---|---|
| Matches of both kinds start without asking the website and are never reported. | Players can learn all commands there without changing a rating. |
| The chat says so before the countdown and at the end. The plugin in use says nothing. | When the setting is forgotten, two teams could play for their rating, and a referee would have to enter the match. They read it in time for `/cancel`. |
| No token is needed. When one is given, it has to work as on any server. | An operator does not have to ask an admin for practice. A mistyped path still shows at once. |
| There is no minimum duration. | It decides what the league counts, and nothing counts here. |
| A global login is still needed. | The plugin keeps the play time by BZID. |

### More Than One Map

The league plays on several maps, so every report has to name the right one. Decided on 2026-12-27:

| Rule | Reason |
|---|---|
| `MAP_FILE` names a file with the map in its first line. | The plugin in use can read such a file (`MAPCHANGE_PATH`), and operators may have something that writes it. |
| It goes before `MAP`, and that before the name of the world file. | The file knows about a change, a fixed setting does not |
| It is read when BZFS loads a map, not when a match ends. | By then, the file may already have the next map |
| Without a name in the file, the log has a warning, and the next source counts. The plugin in use reports an empty name and says nothing. | A match must not get lost over a name, but the operator has to know |
| A folder, `.conf`, and `.bzw` are left out. | A map changer may write the name of a file. A map should be called the same on every server. |

## See Also

- [match-api.md](match-api.md) -- the specification
- [intent/match-api.md](../intent/match-api.md) -- why the API exists and why its rules are as they are
- [integrations-bzflag.md](integrations-bzflag.md) -- what the website already does with BZFlag: login and server queries
