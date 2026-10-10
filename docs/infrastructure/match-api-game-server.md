# Match API: What the Game Server Can Deliver

The second step after the specification: for every field and every rule of the
[specification](match-api.md), where a BZFlag game server (BZFS) gets it from, and what a
plugin has to do itself. It is the basis for the discussion about the plugin. It decides
nothing.

- **Checked against:** the source of BZFS, branch 2.4, plugin API version 26, on
  2026-10-10. A statement marked "read in the source" was looked up there. "To be tested"
  marks what only a running server can show.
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
| `map` | BZFS has no name for a map. `bz_eGetWorldEvent` gives the path of the world file; plugins are loaded before the world, so a plugin sees it. | The file name, or a setting of the plugin |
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
  keep such players off the team colours during a match, or refuse to start. Whether
  `bz_eGetAutoTeamEvent` can send them to the observers is to be tested.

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
gets in the way when both are loaded is to be tested.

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
| Waiting requests | Kept in memory only | They are lost when the server stops. The plugin has to keep a report on disk until the website answered "ok". |

BZFS has no JSON library, also not in the helpers that come with the plugins. The helpers
do have a reader for configuration files (`PluginConfig`), which fits for the address of
the website and the path of the token file.

## Open Points for the Integration

These are questions, not decisions.

1. Where does the code of the plugin live, and how is it tested without a running game?
2. Which library reads and writes JSON in the plugin?
3. Where does the plugin keep reports that were not answered, and for how long?
4. What is the minimum play time for a player, and on which side is a player counted who
   changed colours?
5. What happens to a player who joins a colour during a match? The side keeps the team
   from the check before the match; that is decided. Open is whether the player may play
   at all, and whether the server asks the website about them.
6. What happens to players without a global login?
7. Who may use the commands? The commands themselves are decided: one to start an
   official match, one to start a fun match, `/cancel` to throw a match away, and
   `/finish` to end it early and report it.
8. What is reported as `map`: the name of the world file, or a setting?
9. How does the plugin name recordings, and does it work next to the recording plugin
   that comes with BZFS?
10. A match on another game type than capture the flag: refused, or played without a report?

## See Also

- [match-api.md](match-api.md) -- the specification
- [intent/match-api.md](../intent/match-api.md) -- why the API exists and why its rules are as they are
- [integrations-bzflag.md](integrations-bzflag.md) -- what the website already does with BZFlag: login and server queries
