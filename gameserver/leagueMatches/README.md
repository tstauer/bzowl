# League Matches: a Plugin for BZFlag Servers

Players start a league match with one command. The plugin asks the league website which teams
are playing, counts captures and play time, records the match, and reports it. A report the
website could not take is kept and sent again, also after a restart of the server.

It talks to a BZOWL website through the [match API](../../docs/infrastructure/match-api.md).

## What You Need

- BZFlag **2.4.12 or later**, built from source. The plugin is compiled together with it.
- A server for capture the flag (`-c`, or a map with bases), started with `-timemanual`.
- Global logins (`-publictitle`, `-publicaddr`, and `-publickey`): players are reported by their BZID.
- A token for this server. A league admin gives it to you. It belongs to this one server; do not share it.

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
   `chmod 600 /path/to/token`. Whoever has it can report matches in the name of your server.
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
6. Try the token: two players on two colors type `/fm`. When the sides are announced, it works.
   `/cancel` stops the match again.

Without `-time`, a match takes 30 minutes. The league has a minimum, usually 15 minutes; with a
shorter time limit no match starts.

If the server has the plugin from before the match API, remove it. Both take the same commands.
The same goes for a plugin that records every timed match: only one of them can record.

## Commands

For players with a global login and the permission `spawn`. Observers cannot start or end a match.

| Command | What it does |
|---|---|
| `/official [seconds]`, `/offi` | Starts an official match, after a countdown of 10 to 60 seconds |
| `/fm [seconds]` | Starts a fun match |
| `/pause`, `/resume` | Stops the clock, and lets it run again |
| `/finish` | Ends the match early and reports it, once it has reached the minimum of the league |
| `/cancel` | Throws the match away. It is never reported. |
| `/spawn <player>` | Lets a player play and use these commands until they leave. Needs the permission `ban`. |

`/countdown` and `/gameover` are switched off, so that nobody starts or ends a match past the plugin.

## Good to Know

- **Everybody needs a global login.** While a match is on, players without one can only watch.
- **A player is reported** after at least 5 minutes of play, on the color they were on longer.
  Pauses do not count, and neither does waiting to spawn. A player can join during a match.
- **The recording** is named after the start in UTC, the kind of match, and the sides:
  `20261003-1800-official-Maverics-vs-Red.rec`. A cancelled match is recorded, too.

## When Something Goes Wrong

| The players or the log say | What to do |
|---|---|
| `did not answer` | The website is down, or `WEBSITE` is wrong. It has to be the final address: a redirect is not followed. |
| `The server token is not valid.` | Ask a league admin for a new token, replace the file, and start the server again. Reports that were waiting go out then. |
| `NOT take the match` | The reasons follow. The report is in the directory `refused` below your directory for reports. A referee can enter the match by hand from it. |
| `could not be written` | The user of the game server may not write to the directory, or the disk is full. |

Files in the directory for reports wait for the website. You do not have to touch them. After
seven days (the league sets this) the website takes them no more, and they move to `refused`.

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
