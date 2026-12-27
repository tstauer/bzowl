# Match Reports in the Format From Before the Match API

For a league whose game servers still have the plugin from before the
[match API](match-api.md). They can report to this website without a new plugin: the
operator changes one line of its settings.

- **Status:** built and tested, also with the real plugin (version 1.1.6 of 2017) on a real
  game server. **Off by default.** Meant for the time until the servers have the new plugin.
- **Decided by the project owner on 2026-12-26:** the format comes before the new plugin; an
  official match without a league team is kept as a fun match; the format is off until a
  league switches it on.
- **The format:** it was never written down. It is read from the
  [source of the plugin](https://github.com/allejo/LeagueOverseer/blob/release/leagueOverSeer.cpp).

## Switching It On

In `config/services.yaml`, then clear the cache:

```yaml
match_api.v0.enabled: true
match_api.v0.path: '/api/v0/matches'
```

The path has to start with `/api/`. When the league keeps its domain, set the path the servers
report to today, for example `/api/leagueOverseer`.

Then make a token for every server and hand it to its operator. A name with spaces needs the quotes:

```bash
docker compose exec -u www-data php ./bin/console app:server:token "<id or name>" --env=prod
```

Moving from an old website: see [Before a Move](#before-a-move).

Switch it off again once every server has the new plugin.

## For the Operator of a Game Server

1. Open the settings file of the plugin. Put a name for your server and its token into the
   address, in front of the host:

   ```ini
   [leagueOverSeer]
   LEAGUE_OVERSEER_URL = https://my-server:TOKEN@league.example.org/api/v0/matches
   ```

   Use `https` and the final address: the plugin does not follow a redirect. The name can be
   anything without a colon. The admins see it in the log of their web server.
2. Protect the file: whoever reads it can report matches in the name of your server.
3. Set `DEBUG_LEVEL = 0` in the same file, start the server again, and look into its log. Right
   after the start, the plugin asks for the team names. With a wrong token the log then says
   `The server token is not valid.`; with the format switched off, `The website does not take
   reports from this version of the plugin at this address.` An address that leads elsewhere can
   leave no trace. So ask a league admin whether your server got in: the access log of their web
   server has the name you chose, and 200 when it works. Leave `VERBOSE_LEVEL` alone: with it, the
   token goes into the log.
4. After a match, everyone on the server reads in the chat that it was saved, with the new
   ratings, or why not.

**When a match was not saved,** the plugin does not send it again. A referee enters it by hand.

## Before a Move

A new website gets its servers with the import, on the moving day. The operators need their token
earlier:

1. For every server, `app:server:token --prepare` makes a token and its hash without storing
   anything. Give the token to the operator. Keep a list of server names and hashes; it is no
   secret. The hash is the one that starts with `sha256:`.
2. The operator enters the token. The old website does not mind: it ignores the name and the token.
   Its admins could read them, though, so they have to be people you trust with this.
3. On the moving day, after the import: `app:server:token "<name>" --hash=<hash>` for every server.
4. Check that every server gets in. The access log of the web server has the name from the address
   and the result, 200 or 401, as soon as a player with a global login joins or the server starts.
   Matches and wrong tokens are also in [the log of the match API](match-api.md#the-log).

If the domain changes, the operators can only change the address on the moving day.

## What the Servers Ask

One address, method `POST`, a form. The field `query` says what the server wants.

| `query` | When | Answer |
|---|---|---|
| `reportMatch` | After a match | Sentences for the chat, one per line, at most 127 bytes each. Also for every error. |
| `teamNameQuery` | A player with a global login joins | JSON: `{"bzid": "…", "team": "…"}`, an empty name without a team. `{}` for every error. |
| `teamDump` | Once, when the server starts | JSON: `{"teamDump": [{"team": "…", "members": "…,…"}]}`. A sentence for an error: the plugin writes it into the log. |

The plugin sends a text answer to everyone in the game and keeps JSON to itself, whatever it had
asked for. That is why a player who joins is never answered with a sentence, except while PHP is
down (see below).

The token arrives as `Authorization: Basic`, with the token as the password. It works at this address
only; the rest of the match API still wants `Authorization: Bearer`.

When PHP is down or takes too long, the web server sends a sentence as plain text for every address
below `/api/` (`docker/nginx/nginx.conf`): the plugin would keep a page in HTML to itself, and
nobody would notice that a match was lost. It cannot tell a match from a player who joins, so
everyone reads the sentence then, too. The sentence does not say that a match was lost: PHP may
have stopped after it was saved, and somebody would enter it a second time. A web server or proxy
of your own should do the same.

## What Is Different From the Match API

The report passes the same checks and is stored the same way. But the format says less:

| Rule | Reason |
|---|---|
| The website works out the sides when the report arrives, from who is in which team at that moment. | The plugin does not ask before the match. |
| Somebody without an account does not stop the match. They are left out, and their side counts as a color. | The match has been played. |
| Banned players do not stop a match either. | As above. |
| An official match without a league team is stored as a fun match, and the chat says why. | It was played, but it can count for nothing. |
| A team against itself is refused as an official match. As a fun match, its sides are named after their colors. | The team name would not tell the sides apart. |
| A fun match needs two players on each side, an official match one. | The plugin reports a cancelled fun match like a complete one. Its lists name only those who played long enough (2/7 of the match), so they are empty then. A side of guests only looks the same and is refused, too: a guest has no number to put on the list. |
| The duration is always the time limit, also when `/finish` ended the match early. | The plugin sends nothing else. The rating then counts the match as a full one. |
| The start is the time of the report minus the duration. | The plugin sends the end only. After a pause, the start is a little too late. |
| The same report twice is one match: server, address, and end make its id. The chat then says that it was reported before. | The format has no id. |
| A server that names another address than the one on its entry is let in. This is a warning in [the log of the match API](match-api.md#the-log). | It can mean that two servers share a token, or only that a server is behind a router. |
| The IP addresses of the players in the form are not read. | Nobody here needs them. |

## Where It Is in the Code

| Part | File |
|---|---|
| Settings and the check of the path | `src/Service/MatchApiV0Settings.php` |
| The token from the address | `src/Security/ServerTokenAuthenticator.php` |
| Entry point | `src/Controller/MatchApiV0Controller.php` |
| From the form to a report | `src/Service/MatchApiV0ReportService.php` |
| Sentences for the chat | `src/Service/MatchApiV0Chat.php` |
| Errors as sentences | `src/Subscriber/MatchApiV0Subscriber.php` |
| Team names | `src/Service/MatchApiV0TeamNames.php`, with the list from `src/Service/MatchApiTeams.php` |

## See Also

- [match-api.md](match-api.md) -- the match API and its implementation status
- [intent/match-api.md](../intent/match-api.md) -- why reports need a token
- [operations/import.md](../operations/import.md) -- moving an old website
