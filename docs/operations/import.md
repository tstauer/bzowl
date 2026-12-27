# Taking Over the Data of an Old Website

Two commands read the database of an old league website and write its data into an
**empty** BZOWL:

| Command | Reads |
|---------|-------|
| `app:import:bzion` | a bzion database, release 0.10.1 |
| `app:import:bz-owl` | a bz-owl database, version 5 |

> **Agent safety note.** These commands write to the database of the website. Do not run
> them outside the tests unless the user asks for it and names the target.

## Moving day

### Weeks before

1. Ask whoever runs the old website for the structure of its database, without data:

   ```bash
   mysqldump --no-data DATABASE > schema.sql
   ```

   For bzion also the output of `SELECT version, migration_name FROM migration_log`, for bz-owl the
   `db.version` in `misc_data` and the time zone in its settings. A database this command does not
   know stops it before anything is written, but on that day it is too late for a change.
2. Rehearse with the real data into a second, empty BZOWL. Read the report, look at a few players,
   teams, and matches, then delete that copy with its report and pictures: it has private messages.
3. Compare the roles of the old website with the groups of the forum. Only those give rights here
   (the forum groups in `config/services.yaml`), and only at the next login.
4. Give the game servers a way to report matches. The plugin of the old websites can report here
   once its format is switched on, and every operator needs a token before the day
   ([../infrastructure/match-api-v0.md](../infrastructure/match-api-v0.md#before-a-move)). Without
   it, referees enter each match by hand.
5. Announce what changes for the players: ratings are worked out anew by our rules, private messages
   are in "Inbox" and "Sent", open invitations are gone, and e-mails are off until a player turns
   them on.

### On the day

Choose one without scheduled matches.

1. Put the old website into its maintenance mode, so nothing changes any more. Its picture files
   have to stay reachable.
2. Install BZOWL ([install.md](install.md)) with an empty database, and keep it closed: nobody may
   log in before the import, or it stops.
3. Create a database user for the old database that may only `SELECT`. When it is on another server,
   connect through an SSH tunnel.
4. Run the command as the user of the web server, else that one cannot read the pictures. Leave out
   the password; the command asks for it.

   ```bash
   docker compose exec -u www-data php ./bin/console app:import:bzion 'mysql://reader@HOST:3306/DATABASE' https://old.example.org --env=prod --no-debug
   ```

   ```bash
   docker compose exec -u www-data php ./bin/console app:import:bz-owl 'mysql://reader@HOST:3306/DATABASE' --timezone=Europe/Berlin --env=prod --no-debug
   ```

5. Read the report before you answer "yes". 100,000 messages and 12,000 matches took three minutes
   for the trial, and as long again for writing.
6. Dump the new database, then log in, look around, and choose captains for the teams the report
   names.
7. Enter the prepared token of each game server (`app:server:token "<name>" --hash=<hash>`), check
   that every server gets in, and open BZOWL.

**The way back:** until BZOWL is open, ending the maintenance mode of the old website is enough.
Agree beforehand until what time that is possible and who decides: what players do here after the
opening does not go back.

**Afterwards:** delete the reports below `var/`. Agree how long the old database is kept, and who
deletes it: it has e-mail addresses, IP addresses, and private messages.

## How a run goes

1. The command asks for the password of the old database. It refuses an address that has one:
   when a command fails, the console writes the whole command line into the log.
2. It only reads from the old database, in one read-only transaction, so it sees the same state
   from the first row to the last. A database user that may only `SELECT` is better still.
3. It stops when BZOWL is not empty, when a column is missing, or when a status has a value it
   does not know. Ordinary leftovers, such as two players with one name, do not stop it.
4. It writes everything once as a trial and takes it back. The report is therefore exact: how
   much was found, taken over, and left out. The names are in a file below `var/`.
5. It asks whether to write. "No" is the default, and leaves nothing behind.
6. It fetches the pictures of players and teams, then writes all of it in one transaction. After a
   failure the database is empty as before, and the fetched pictures are deleted again.

It refuses to run in debug mode (`--no-debug` turns it off): there every query is logged with
its values, private messages included. The text and the subject of a private message are never
in the report or in an error.

## What the code looks like

- `src/Service/Import/Importer.php` -- the run above, for every old website
- `src/Service/Import/OldDatabase.php` -- the connection that only reads
- `src/Service/Import/PictureImport.php` -- the pictures, from the old web server
- `src/Service/Import/OldWebsite.php` -- what differs from one old website to the next
- `src/Service/Import/PlayerImport.php`, `TeamImport.php`, `ServerImport.php`, `MatchImport.php`,
  `MessageImport.php` -- write what both websites have, from the `Old...` objects beside them
- `src/Service/Import/BzionWebsite.php` -- the tables of bzion, with `BzionMatches.php` and
  `BzionMessages.php` beside it
- `src/Service/Import/BzOwlWebsite.php` -- the tables of bz-owl, with `BzOwlMatches.php` and
  `BzOwlMessages.php` beside it
- `tests/Command/ImportCommandTestCase.php` -- an old database as a small SQLite file

## What becomes of the data

- **Numbers:** players, teams, matches, news, and messages keep their old ids, so old links with
  a number still lead to them (`src/Controller/OldAddressController.php`).
- **Names** are unique here without regard to case and accents. Of two players with one name, the
  one who was here last keeps it; the other gets the old number, "Name_12". So does every account
  without a forum number, since nobody can log in with it.
- **Accounts:** disabled and test accounts come with the login disabled, deleted ones stay
  deleted, both without their description. The old mark `banned` of bzion counts for nothing: its
  list of bans says who is banned.
- **Teams:** a disabled or deleted team is deactivated, without captain and members; a deleted one
  without a match stays out. A captain who is no longer a member is not taken over, and the report
  names the team: an admin has to choose one. A team without members is deactivated. A name the
  team form refuses today stays until somebody saves that form.
- **Pictures** come from the web server of the old website: JPEG, PNG, or WebP, up to 2 MB, as the
  forms here have it. One that is gone stops nothing; the player or team can upload it again. For
  bzion the operator names the website, and nothing leads away from it. For bz-owl the players
  typed the addresses in, so none may lead into the network of our server.
- **Matches:** every rating is worked out anew by our rules. An official match shows the team of
  a side, or its color when it has none; every other match becomes a fun match and shows its
  colors ([../domain/matches.md](../domain/matches.md), "Sides without a team"). An official match
  of two colors becomes a fun match. A match with a side that has neither stays out: the database
  would take it, but nothing could name the side.
- **Private messages** come over for the players who are in the conversation today, and for nobody
  else: who left has no copy, not even of what they wrote, and gets no answer to it. Deleted
  conversations, hidden messages, and the website's own notes stay out. Each message answers the
  one before it, own ones are in "Sent", and only the last one can be unread. They name the
  players of today, not a team. No e-mail is sent for them. Marks such as `**` stay in the text.
- **Bans:** only public ones that keep a player out of matches. Of several running bans of one
  player the longest comes over. The report names the hidden ones that still run.
- **Maps:** bzion has a list of maps, bz-owl none, so its matches come without one. Each match
  keeps the name of its map. The alias is the name a game server reports, so it becomes a rule
  "counts as" ([../domain/matches.md](../domain/matches.md), "Two names for one map"): matches
  before and after the import show the same map. An alias that is the name of another map, or taken
  already, stays out, and the report names it. Pictures, descriptions, and settings of maps stay
  out, and so do the server and the recording of a match.
- **Servers:** the active ones, without access to the match API: `app:server:token` gives it.
- **News and pages** that were reachable by link only are listed here. The report names them.
- **Pages** are Markdown on both sides, so each has a first version and can be edited at once.
  `rules` and `faq` become "Rules" and "FAQ". The old front page stays out. A page at an address
  this website needs stops the import.

### Only for bzion

- **Start of a match:** a game server reported a match when it was over, and bzion stored that time.
  Such a match names nobody who entered it, so its start is the stored time minus the duration. The
  duration is the time limit: after a pause the start is a little too late, and for a match that was
  finished early it is too early. When a referee corrected the time of such a match, the duration is
  taken off all the same.
- **Matches entered by hand** keep their time. The form did not say whether it asked for the start
  or the end.

### Only for bz-owl

- **Time zone:** it stored most times in the time zone of its settings, so `--timezone` is required.
- **Accounts** marked "banned" become active with a ban without an end: there is no other list.
- **Missing teams and authors:** it deleted some of them for good. Their matches and messages
  come over with a stand-in, "Deleted team 12" or "Deleted player 12".
- **Matches** are official and have no players. A match counts as entered at its end, by whoever
  the oldest entry of its history names.
- **Matches from game servers:** the script that took their reports stored the end of a match, in UTC,
  under an account chosen in its settings. Name that account with `--game-server-account=NUMBER`, and
  such a match starts at the stored time minus the duration, with the limits described for bzion above.
  Without the option these matches come over at a wrong time, and nothing in the database gives them
  away but the account. This shows who entered the most matches. The name is empty when the old
  website deleted the account; its number works all the same:

  ```sql
  SELECT m.userid, u.name, COUNT(*) FROM matches m LEFT JOIN users u ON u.id = m.userid GROUP BY m.userid, u.name ORDER BY COUNT(*) DESC LIMIT 5;
  ```
- **Private messages** come over for whoever has a copy. A sender who deleted theirs does not get
  it back, but answers still reach them.
- **Old marks** such as `[b]`: news and team descriptions come over as the HTML the old website made
  of them, which is Markdown, too. A team description that changed after that comes over with its
  marks, and the report counts those. Player descriptions and messages are plain text here.
- **Pages** are HTML and stay marked as old texts, without a first version. The text of the old
  front page becomes the one above the news. Pages of other add-ons stay out.

## See also

- [install.md](install.md) -- installing BZOWL
- [../domain/users.md](../domain/users.md) -- accounts, their status, and bans
