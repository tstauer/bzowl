# League Matches: a Plugin for BZFlag Servers

Players start a league match with one command. The plugin asks the league website which teams
are playing, counts captures and play time, records the match, and reports it. A report the
website could not take is kept and sent again, also after a restart of the server.

It talks to a BZOWL website through the [match API](../../docs/infrastructure/match-api.md).

## What You Need

- BZFlag **2.4.12 or later**, built from source. The plugin is compiled together with it.
- A server for capture the flag (`-c`), started with `-timemanual`.
- Global logins (`-publictitle`, `-publicaddr`, and `-publickey`): players are reported by their BZID.
- A token for this server. A league admin gives it to you. It belongs to this one server; do not share it.
  A [server for practice](#a-server-for-practice) needs none.

## Build

Copy this directory into the source of BZFlag, and build that with the plugin:

```bash
cp -r leagueMatches /path/to/bzflag/plugins/
cd /path/to/bzflag
./autogen.sh
./configure --enable-custom-plugins=leagueMatches
make && sudo make install
```

## Set Up

1. Put the token into a file of its own, and let only the user of the game server read it:
   `chown` it to that user, then `chmod 600 /path/to/token`. Whoever has the token can report
   matches in the name of your server.
2. Copy [leagueMatches.cfg](leagueMatches.cfg), and fill in the address of the website, the
   file with the token, and a directory for reports. Every game server needs its own directory.
3. Load the plugin. In the configuration of the server:

   ```text
   -loadplugin leagueMatches,/path/to/leagueMatches.cfg
   -timemanual
   -time 1800
   -recdir /path/to/recordings
   ```

4. Let players use the commands: they need the permission `spawn`. Usually everyone with a
   global login has it.
5. Start the server and look into its log. `leagueMatches: ready` means that the settings are
   complete. `leagueMatches: NOT WORKING:` is followed by what is missing; the server runs on
   without the plugin.
   A moment later, `the league website answers` means that your token works. A line with
   `no new team names` says why not.
6. Try a match: two players on two colors, both with an account on the league website, type
   `/fm`. When the sides are announced, it works. `/cancel` stops the match again.

Without `-time`, a match takes 30 minutes. The league has a minimum, usually 15 minutes; with a
shorter time limit no match starts.

If the server has another plugin for league matches, take its `-loadplugin` line out: both take
the same commands. What changes for you and the players stands
[below](#if-you-had-the-league-plugin-from-before).

Only one can record at a time. With `-recbuf`, or a plugin that records every timed match, matches
have no recording of this plugin; the log says so. The game keeps the last 16 MB of a match. An
admin can raise that with `/record size <MB>`.

Do not use the score limits `-mts` and `-mps`: the game stops at one, but the match is only over
when its time is.

## More Than One Map

Every report names the map. The plugin finds the name when the server loads a map, and writes it into
the log: `leagueMatches: the map is hix`. It takes the first of these that has a name:

1. The first line of the file `MAP_FILE`. Use it when something changes the maps of your server and
   writes the current one into a file. If you had `MAPCHANGE_PATH` before, it is the same file. It
   has to be written before the map is loaded.
2. `MAP`, for a server that always has the same map
3. The name of the world file: `maps/hix.bzw` is `hix`. When every map has a world file of its own,
   you need no setting.

A folder, `.conf`, and `.bzw` in `MAP_FILE` are left out. Agree with the other operators on the names,
so that a map is called the same on every server.

## A Server for Practice

With `MATCH_REPORTS = off` in the settings, players can try all commands and break nothing, because
the server reports nothing:

- `/official` and `/fm` start at once, also when the website is down. Before the countdown, everybody
  reads `Practice only`, and that the match does not count. At the end they read it again.
- A match can be as short as the players like: `/finish` works at any time. It is recorded as usual.
- You need no token. Leave out `WEBSITE`, `TOKEN_FILE`, and `REPORTS`. When you have a token and keep
  the first two, players still have their team names next to them.

Before you switch it off on a server of the league, wait until its directory for reports is empty:
reports that are still there are not sent.

## Commands

For everyone with a global login and the permission `spawn`. Observers can pause a match, but not
start or end one.

| Command | What it does |
|---|---|
| `/official [seconds]`, `/offi` | Starts an official match, after a countdown of 10 to 60 seconds |
| `/fm [seconds]` | Starts a fun match |
| `/pause`, `/resume` | Stops the clock, and lets it run again |
| `/finish` | Ends the match early and reports it, once it has reached the minimum of the league |
| `/cancel` | Throws the match away. It is never reported. |
| `/spawn <player>` | Lets a player play until they leave. With a global login, they can use these commands as well. Needs the permission `ban`. |

`/countdown` and `/gameover` are switched off, so that nobody starts or ends a match past the plugin.

## Good to Know

- **Everybody needs a global login and an account on the league website.** Without one, the match
  does not start. While a match is on, players without a global login can only watch.
- **When the website does not answer** within 15 seconds, an official match does not start. A fun
  match does, as color against color, and is reported once the website is back. Nobody was checked
  then: a banned player can take part, and who has no account will not be recorded. When the website
  goes down during a match, nothing is lost.
- **A player is reported** after at least 5 minutes of play, on the color they were on longer.
  Pauses do not count, and neither does waiting to spawn. A player can join during a match.
- **The league team is shown next to each player,** in place of the text they chose themselves.
  Who has no team has no text. The names are read every five minutes; after a change of teams, a
  player has to join again. Players need the permission `showMotto`, which everyone has unless you
  took it away. `TEAM_NAMES = off` in the settings switches it off.
- **A match that ends early counts** from the minimum of the league on, also when all players leave
  or the server stops. When a side is empty before the start, the countdown stops. It also stops when
  a player joins a side after the website was asked: start the match again, so that they are checked.
- **The recording** is named after the start in UTC, the kind of match, and the sides:
  `20261003-1800-official-Maverics-vs-Red.rec`. A cancelled match is recorded, too.

## When Something Goes Wrong

| The players or the log say | What to do |
|---|---|
| `does not answer` | The website is down, or `WEBSITE` is wrong. It has to be the final address: a redirect is not followed. |
| `The server token is not valid.` | Ask a league admin for a new token, replace the file, and start the server again. Reports that were waiting go out then. When an admin fixes it on the website instead, you do not have to do anything: they go out within ten minutes. |
| `NOT take the match` | The reasons follow. The report is in the directory `refused` below your directory for reports. Send the file to a referee, who can enter the match by hand: it has the start in UTC (`started_at`), the length in seconds, and the captures (`score`) and players of each color. |
| `could not be reported in time` | The website or the token did not work for a week. As above: the log names the file. |
| `could not be written` | The user of the game server may not write to the directory, or the disk is full. |
| `cannot be read and is left there` | A damaged file. If it still has a readable match, a referee can enter that by hand; then delete the file. |
| `MAP_FILE` ... `cannot be read` | The path is wrong, the file is empty, or the user of the game server may not read it. Matches are reported all the same, with the name from `MAP` or of the world file. |
| `has no recording` | Something else records already, or the directory for recordings is wrong. |

Files in the directory for reports wait for the website. You do not have to touch them. After
seven days (the league sets this) the website takes them no more, and they move to `refused`.

## If You Had the League Plugin From Before

| Before | Now |
|---|---|
| A cancelled fun match was reported. | `/cancel` never reports. `/finish` ends a fun match early and reports it. |
| A match everybody left was thrown away. | It is reported from the minimum of the league on. |
| `/finish` worked from half time on. | From the minimum of the league on, usually 15 minutes |
| A match started without the website. | A fun match still does. An official one needs an answer. |
| Two or more players on each side | One is enough. |
| Players without a global login or an account could play. | They stop the start. |
| Players counted after 5 minutes, in a fun match after 2/7 of it. | After 5 minutes in every match |
| `MAPCHANGE_PATH`, with `ROTATIONAL_LEAGUE`, was the file with the name of the map. | [`MAP_FILE`](#more-than-one-map), alone |
| `DISABLE_MATCH_REPORT` switched reports off. | [`MATCH_REPORTS = off`](#a-server-for-practice). Players read that the match does not count. |
| `DISABLE_TEAM_MOTTO` switched off the team names next to the players. | `TEAM_NAMES = off` |

## Work on the Plugin

The rules of a match are in `core/`, which knows nothing about BZFlag. `leagueMatches.cpp`
connects it with the game. From the root of the repository:

```bash
make test-plugin
```

runs the tests of `core/`, and

```bash
make trial-plugin
```

plays whole matches on a real game server against a real website, all in containers. It needs
the source of BZFlag 2.4 in `bzflag/`. Its clock runs 20 times as fast.

`third_party/json.hpp` is [JSON for Modern C++](https://github.com/nlohmann/json) 3.12.0 (MIT license).
