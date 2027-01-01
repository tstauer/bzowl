# Matches Domain

## Overview

Matches record competitive games between teams and drive the ELO rating system on two
levels: each result entry links a team to its score and team-rating change, and each
recorded participant carries an individual player-rating change. The ELO calculator
determines new ratings based on win probability, K-factor, and match duration; teams and
players share one rule set and one replay mechanism.

## Key entities

### MatchEntity (`src/Entity/MatchEntity.php`, table: `bzowl_match`)

| Field          | Type / Mapping                                | Notes                                  |
|----------------|-----------------------------------------------|----------------------------------------|
| id             | int, auto-generated                           | Primary key                            |
| timestamp      | DateTimeImmutable, UTC instant                | When the match was played              |
| duration       | DateInterval, default PT30M                   | Match length (default 30 minutes)      |
| type           | MatchTypeEnum (string(10), default `official`)| `official` counts toward the rating, `fun` is consequence-free |
| map            | string(100), nullable                         | The name of the map, from the game server's report or a referee; null when nobody said it. Shown through `MapRules`, see "Two names for one map" |
| server         | ManyToOne -> ServerEntity, nullable           | Where it was played, from the report or a referee; null when nobody said it, or once the server was deleted (`ON DELETE SET NULL`) |
| results        | OneToMany -> MatchResultEntity                | Cascade persist + remove, orphanRemoval|
| createdBy      | ManyToOne -> UserEntity (public readonly, required) | Who entered the match; set in the constructor, never changed |
| createdAt      | DateTimeImmutable, UTC instant, readonly, required | When the match was entered; legacy matches have the end of the match |
| lastModifiedBy | ManyToOne -> UserEntity (private, nullable)   | Who last changed the match after it was entered; null until someone does |
| lastModifiedAt | DateTimeImmutable, UTC instant, nullable      | When that change happened; null until someone changes the match |
| submissionKey  | string(32), nullable                          | Hash of the new-match form's one-time key and what was sent; unique with `created_by` (`uniq_match_submission`); null for API matches and older ones |

Constructor: `new MatchEntity(UserEntity $createdBy, DateTimeImmutable $createdAt = now)`.
Methods: `addResult(MatchResultEntity)`, `removeResult(MatchResultEntity)`.

### MatchResultEntity (`src/Entity/MatchResultEntity.php`, table: `bzowl_match_result`)

| Field     | Type / Mapping              | Notes                               |
|-----------|-----------------------------|--------------------------------------|
| id        | int, auto-generated         | Primary key                          |
| match     | ManyToOne -> MatchEntity    | Not nullable                         |
| team      | ManyToOne -> TeamEntity, nullable | Null for a side without a league team; inversedBy matchHistory |
| score     | int, default 0              | Points scored in the match           |
| teamColor | string(20), nullable        | Color played in; the form offers the game's five (`TeamColorType`) |
| oldRating | int, nullable               | ELO rating before the match; null for unrated (fun) matches |
| newRating | int, nullable               | ELO rating after the match; null for unrated (fun) matches  |
| participations | OneToMany -> MatchParticipationEntity | Cascade persist + remove, orphanRemoval; who played for this side, with player ratings |

Methods: `addParticipant(UserEntity)`, `removeParticipant(UserEntity)` (convenience API
that creates/removes participation rows), `addParticipation(MatchParticipationEntity)`,
`removeParticipation(MatchParticipationEntity)`, `getParticipants(): list<UserEntity>`
(derived view — the participations collection is the single source of truth).
`removeParticipation()` deliberately keeps the `matchResult` back-reference so the audit
listener can still stamp the parent match when the orphan row is deleted.

### MatchParticipationEntity (`src/Entity/MatchParticipationEntity.php`, table: `bzowl_match_participation`)

One user's participation in a match on one team's side — the player-level counterpart
to the result row's team ratings. Replaced the former attributeless join table
`bzowl_match_result_participant` (migration `Version20260922120000`, carries existing
participant rows over with null ratings).

| Field       | Type / Mapping                          | Notes                                            |
|-------------|-----------------------------------------|--------------------------------------------------|
| id          | int, auto-generated                     | Primary key                                      |
| matchResult | ManyToOne -> MatchResultEntity          | Not nullable, inversedBy participations          |
| user        | ManyToOne -> UserEntity                 | Not nullable                                     |
| oldRating   | int, nullable                           | Player rating before the match; null for unrated |
| newRating   | int, nullable                           | Player rating after the match; null for unrated  |

Unique constraint on (match_result_id, user_id): a user participates at most once per
team side.

### MapAliasEntity (`src/Entity/MapAliasEntity.php`, table: `bzowl_map_alias`)

One name of a map counts as another (see "Two names for one map" below).

| Field    | Type / Mapping           | Notes                                            |
|----------|--------------------------|--------------------------------------------------|
| alias    | string(100)              | The name that counts as another                  |
| aliasKey | ASCII string(64), unique | SHA-256 of the folded alias, so "HiX" and "hix" have one rule |
| name     | string(100)              | The name it counts as; it may have a rule itself |

## Business rules

- Each match has at least 2 team results; the create form starts with 2. Teams are
  added and removed in the form (`collection_controller.js`, design/daylight "Matches:
  more than two teams in the form"). There is no upper limit unless the container
  parameter `match.max_teams` in `config/services.yaml` sets one; a stored match with
  more teams (a game server reported it) can still be corrected, as its own number of
  teams is its limit (`MatchEditType::maxTeams()`). The match API keeps its own 2 to 4
  sides, the game's colours.
- The form's official card says what the match counts toward, by the number of sides and
  how many have no league team (`MatchEditType::officialCounts()`, `match.type.official_text`);
  the script swaps the text with the same rule (`collection_controller.js`).
- **Sides without a team:** a side may have no league team, only a color. It is named after
  it, "Red" (`MatchResultEntity::sideName()`). A side always has a team or a color; whatever
  stores a match checks that, the database does not. Such a side has no team rating, and
  the team it plays keeps its own; only the players are rated, when both sides have some.
  The reasons are in [intent/match-api.md](../intent/match-api.md#what-a-match-is). Queries
  that load a match with its sides join the team with `leftJoin`: an inner join drops the
  side, and the replay would take the match for unrated. Where its name stands alone, the
  macro `side_label()` (`templates/components/team_match.html.twig`) writes the link to the
  team or the dot and the color, which has no page. `MatchViewData::hasSideWithoutTeam()` and
  `hasOnlyPlayersRated()` tell the pages what the match counted for.
- A team plays a match at most once. The form checks it for any number of rows
  (`MatchEditType::validateTeamsDiffer()`): each repeat gets the error at its own team
  field and names the row that chose the team first ("Choose a team other than team 1.").
  The match API refuses an official match of a team against itself (`MatchLineupService`). In a
  fun match, a team that trains stands on both sides as a colour.
- Every Team field of a new match starts on "Choose a team" and refuses to stay there.
  "No league team" is an answer of its own (`MatchResultType::NO_TEAM`), so the field is a
  `ChoiceType`: null alone could not tell the two apart. Such a side needs a color, no
  other side may have the same one (two league teams may), and an official match needs at
  least one league team (`MatchEditType::validateSidesWithoutTeam()`).
- Team match scores are never negative (BZFlag rule, `PositiveOrZero` in `MatchResultType`); individual player scores can be, but are not modelled yet.
- The match form takes scores up to 2,147,483,647, the most the column holds (`MatchResultType`).
- In the form a new result has no score until one is typed (`MatchResultType`); an empty one is refused, so a forgotten score is never stored as 0.
- Match results cascade on persist and remove; orphan removal is enabled.
- Every match has a `type` (`MatchTypeEnum`): **official** matches feed the ELO team rating, **fun** matches are consequence-free and carry null ratings (product decision 2026-09; a `special` type can be added as a single enum case later). The type is editable; changing it recalculates the chain (see replay below).
- Ratings are applied on create and edit, and the whole later chain is replayed (see `MatchRatingService` below) — also after deletions.
- The same new-match form sent twice (a double click, a retry after a lost answer) stores
  and rates the match once. The form carries a one-time key (`SubmissionKeyType`, option
  `with_submission_key` on `MatchEditType`; the edit form has none), stored together with
  what was sent. A repeat by the same user leads to the stored match; two at the same
  moment are settled by the unique index. The same form changed after sending (restored
  with Back) enters the changed match. Once the match is deleted, the same form enters
  it again. Column and index came with
  migration `Version20261031081529`. See
  [patterns/add-form-type.md](../patterns/add-form-type.md#6-forms-that-create-something).
- A team's `matchHistory` collection determines whether the team can be hard-deleted or must be deactivated (see teams domain).
- The match form offers 15, 20, 30, and 45 minutes, and the match's own length when a server
  reported another one, so a correction never changes the duration by itself.
- **Map:** a game server's report fills it in, and referees enter or correct it in the match
  form. `MapName::clean()` makes one name of `maps/hix.bzw`, `hix.conf`, and `hix`; the receipt
  keeps what the server sent, and a repeated report never undoes a correction. The form offers
  the maps of earlier matches, so no list has to be maintained: "Not known" first, "Another
  map…" last, for a name typed by hand (`MatchMapType`). Names that differ in case or accents
  only stand there once. The match page and the home page's latest results name the map, the
  match list does not, but can be searched by it (see "The search"; decided by the user on
  2026-12-27 and 2026-12-28).
- **Server:** filled in and corrected like the map, from the list of servers. The recording on
  the match page names the server of the receipt instead, as the file lies there whatever a
  referee corrects.
- **Two names for one map:** when a map gets a new file name, "hix-2026" would be another map than
  "hix". On `/matches/maps` ("Maps" in the account menu) those with MATCH_EDIT let one name count as the
  other. That stores a rule (`MapAliasEntity`), never automatically, and changes no match:
  `match.map` stays as reported, and whoever shows or counts maps asks `MapRules::resolve()`. So
  matches to come follow the rule, and taking it back undoes it exactly. Rules can follow each
  other; a circle, possible only when two people save at once, ends by itself. A figure per map
  has to group in PHP after resolving, not in SQL alone.
- Default match duration is 30 minutes; the rating change scales proportionally with the duration (`EloParameters::durationFactor()`).
- The match form finds active players only; a participant who left since stays on the match
  when it is corrected (`PlayerAutocompleteType`, option `stored`).
- Participants are optional per result (best effort; a game server reports them through the match API, see below). When known, they record who played for which team side — used for dispute claims and for the player rating.
- **Player rating:** every recorded participant of an official match is rated individually against the opposing side's *average* player rating, using the same ELO rule set as the teams (`EloCalculator::calculatePlayerRatingChange()`). Player updates are not zero-sum — each participant is updated independently. A player's current rating is derived from their participation history: `MatchParticipationRepository::findLatestRatingForUser()` returns the latest `newRating` across official matches (skipping unrated rows), falling back to the default rating.
- A rated match without recorded participants on **both** sides has no opponent baseline and is skipped for players (stale participant ratings are cleared, mirroring the fun-match rule); the team rating still applies. Player ratings never affect team ratings — the two scopes only share the calculator and the replay pass.

## Audit trail

**Who entered a match, and when** (`createdBy` / `createdAt`) is set once and never
changes. A match entered weeks after it was played still rewrites every later rating
through the replay, so the entry must stay visible after any correction:

- Both are constructor arguments and `readonly`: no form, edit, or listener can change
  them. A match cannot exist without the user who entered it.
- The GUI passes the logged-in user (`MatchController::create()`). A match reported by a
  game server is entered by the technical user "Match API"
  (`MatchReportService::API_USER_NAME`), so API entries need no special case.
- The time defaults to now, in UTC, with or without a logged-in user. Fixtures pass an
  earlier time. The migration `Version20261003114450` made every existing match's last
  change its entry and then cleared `lastModifiedBy/At`: legacy matches get their one
  user (bz-owl kept one per match) and no time, matches from the new app keep the time
  of their last change. bz-owl never recorded when a match was entered, so
  `Version20261003180442` then gave those legacy matches the end of the match
  (`timestamp + duration`) and made the column required.

**Who last modified a match, and when** (`lastModifiedBy` / `lastModifiedAt`) only
records changes *after* the entry, so "modified" simply means "the field is set".
The fields are stamped automatically by
`src/EntityListener/MatchEntityListener.php` (Doctrine `onFlush`), not by controllers, so
the invariant holds for every writing path (GUI today, API tomorrow):

- **Entering a match** is not a modification: a new match, with its results and players,
  keeps both fields empty.
- **A change** to the match (time, duration, type), a result (score, team, colour, added
  or removed), or a player row (added or removed) stamps the match with the current user.
  Result and player rows only dirty their own row, so they stamp their parent match.
- **The rating replay** is not a modification: a correction rewrites the ratings of every
  later match, but rows whose only changes are `oldRating`/`newRating` leave their match
  alone. Nobody changed those matches.
- **Without user context** (CLI fixtures, the match API): nothing is stamped. Fixtures set
  an editor explicitly where they need one. A game server is not a `UserEntity`.
- A match being deleted is never stamped.

## Service layer

### EloCalculator (`src/Service/EloCalculator.php`)

A `final readonly` service implementing the ELO rating algorithm:

- **Win probability**: `prob = 1.0 / (1 + 10^((ratingB - ratingA) / ratingDivisor))`
- **K-factor**: 50 by default
- **Match score**: 1.0 for win, 0.5 for draw, 0.0 for loss — taken from
  `MatchOutcomeEnum::fromScores()`, never re-derived locally
- **Rating change**: `diff = K * (matchScore - probability)`
- **Duration adjustment**: the change scales proportionally to the match length —
  `minutes / fullScoreDuration` (default 30 min), deliberately uncapped so longer
  matches score more (20 min ⇒ 2/3, 45 min ⇒ 1.5×); applied before rounding
- **Rounding** (rule adopted 2026-09-22): changes round to the nearest integer
  (0.5 away from zero), so the applied change stays within half a point of the
  ideal (unrounded) value; any non-zero expectation gap still moves the
  rating by at least one point, so an expected win can never yield zero.
  Replaces the truncation rule (which shrunk every exchange toward zero) and
  the legacy `floor()` rule (which could round an expected win down to zero)
- **Default rating**: 1200 by default

Public API:
- `calculateNewRatings(int $ratingA, int $ratingB, int $scoreA, int $scoreB, DateInterval $duration): array{ratingA, ratingB, change}`
- `calculatePlayerRatingChange(int $playerRating, float $opponentAverageRating, int $scoreOwn, int $scoreOpponent, DateInterval $duration): int` — the player-level counterpart: one player against the opposing side's average player rating (fractional averages allowed), same probability/K-factor/duration/rounding internals
- `getDefaultRating(): int`

### EloParameters (`src/Service/EloParameters.php`)

League rules as a configuration object, wired from the `elo.*` container
parameters in `config/services.yaml` (defaults: rating 1200, K-factor 50, divisor
400.0, full-score duration 30 minutes) — a league can tune the rating system per
deployment without touching code. `durationFactor()` implements the proportional,
uncapped duration scaling (product decision 2026-09); even very short matches
keep a non-zero factor, so teams can see the match counted.

### MatchRanking (`src/Service/MatchRanking.php`)

Single source of truth for "who won". Pure, dependency-free functions over a
`list<int>` of scores, shared by the match views and (via `MatchOutcomeEnum`)
the ELO calculator so the two can never drift apart:

- `ranks(list<int> $scores): list<int>` -- standard competition ranking; tied
  scores share a rank (1, 1, 3, …)
- `isDraw(list<int> $scores): bool` -- true when two or more teams all share the
  same score; tied leaders with teams behind them (e.g. 2:2:-1) are a *shared
  win*, not a draw
- `winnerIndexes(list<int> $scores): list<int>` -- indexes of every rank-1
  result; empty for draws and for matches with fewer than two teams (no win
  without an opponent)

The pairwise counterpart `MatchOutcomeEnum::fromScores(int $scoreA, int $scoreB)`
(`src/Enum/MatchOutcomeEnum.php`) encodes the same rule for the ELO calculator.
`tests/Service/MatchRankingTest.php` contains the cross-check that both agree on
what a draw is (0.5 points ⇔ `isDraw`). Team statistics (won/draw/lost counters)
must reuse this class when they are implemented — never a fresh Twig/SQL
derivation (the legacy `web/CMS/classes/match.php` draw-query bug is the
cautionary example).

### MatchService (`src/Service/MatchService.php`)

- `enter(MatchEntity)` -- stores and rates a match from the new-match form. For the same form sent again (the same user and one-time key) it returns the match stored the first time and rates nothing. Two requests at the same moment are settled by the unique index `uniq_match_submission`: the second gets the first one's match. A match without a key is never taken for a repeat.
- `getListPage(int $page, MatchSearch $search, DateTimeImmutable $now, ?PlayedMaps $maps)` -- one page of the match list, narrowed by the search above it (see "The search" below), (`LIST_PAGE_SIZE` = 50, newest first, ties by id), or null for a page that does not exist (the controller answers 404). Paged through the shared `ListPaginator` (see [patterns/add-paginated-list.md](../patterns/add-paginated-list.md)) over `MatchRepository::createListQueryBuilder()`, which fetch-joins teams, participants, and the users who entered and edited each match — hence `fetchJoinCollection: true`: a plain `LIMIT` on that query would count result rows, not matches. Each match on the page is mapped through `getViewData()`, and the list uses that standing: `templates/pages/match/list.html.twig` is one table with one row group (`<tbody>`) per match. A date row (`<th scope="rowgroup">`, spanning every column) holds the link to the match, the labels "Fun match", "Draw", "Only players rated" (a team against a side without one), "Not rated" (official matches with more than two sides, or against a side without a team where players are missing), and "Only one result recorded" for old single-result matches. Then come one row per team by `rank` (place, team, score, rating after, change): every `isWinner` row is marked (bold, a score tile, hidden ", winner"), a draw marks nobody, and a single result has no place and no winner. The three numbers stand together at the right edge, each in its own column; the team column takes the rest. The rating cell shows `newRating` with the rank image, the change cell the signed `ratingChange()`; both carry the `rating-cell--up`/`--down`/`--zero` class and stay empty when no rating was recorded. The table never restacks; below 37.5 rem the rating and change columns are hidden by CSS (`pages/match.scss`). A pointer tints the team row it is on, keyboard focus the whole match. The design and its reviews: `design/proposals/match-list/README.md`.
- `getViewData(MatchEntity, ?string $map = null)` -- single match detail view. `$map` is the resolved name for a page that names the map in its list (`HomePageService::getLatestResults()`, which reads the rules once); the others leave it out. Besides mapping results (in recorded order) it computes the standing for any number of teams via `MatchRanking`: each `MatchResultViewData` gets a `rank` (standard competition ranking, ties share a rank: 1, 1, 3, …) and `isWinner`; `MatchViewData` exposes `winners` (all rank-1 results) and `isDraw` (two or more teams, all scores equal → no winners). The detail template (`templates/pages/match/_match.html.twig`) renders these as the summary card (winner · when in UTC · duration) above the results table, followed by a muted audit footnote below the results card: "Entered by" (linked name + UTC time), plus a second line "Last modified by" only when `lastModifiedBy` is set, that is, when someone changed the match after it was entered. It only matters in the rare dispute case, so it stays deliberately de-emphasised. It appears on the delete-confirmation page as well (same partial).

The results table carries a **Rating column** between Score and Color: `MatchResultViewData` also carries the stored `oldRating`/`newRating` (and derives the signed `ratingChange()`), rendered as the bold after-state value over a small "+25 · from 1200" line (real minus for losses, "±0" for zero change). The change (`.rating-change`) and "· from 1200" (`.rating-from`, translation `match.label.rating_from`) are separate elements inside `.rating-line`: a theme may emphasise the change, and a line set in bold as a whole outgrew its cell. In the classic table the score and rating cells have no start padding, so the line fits its 10 rem column with the longest values ("−100 · from 1999"); `tests/e2e/match_show.spec.ts` checks it. Direction is carried by the sign, so every theme renders it safely. A theme may colour it with the tokens `--rating-up-color` and `--rating-down-color` (both or neither, see [patterns/add-scss-theme.md](../patterns/add-scss-theme.md)) and add more through the `rating-cell--up`/`--down`/`--zero` classes (Daylight: green rises, plum falls, bold, with an arrow icon). Without the tokens the change is muted here and takes the text colour in the match list, where it is the news of a row. The shared parts of the cell live in `assets/styles/components/_rating-cell.scss`. Three states are deliberate: zero change stays explicit but muted ("rated, nothing moved" ≠ "unrated"); rated matches without stored ratings (legacy rows) render a muted dash per row; unrated (fun) matches omit the column entirely — the type badge next to the outcome label in the summary card already explains why (a hairline outline pill: the filled variant was indistinguishable from the card surface, so users literally could not find it). The label is the shared `common.label.rating` ("Rating", not "Score" — the word "Score" stays reserved for match points, and the team pages use the same shared key for the current rating).
The results table has three layouts, chosen by the width of the table itself (`assets/styles/pages/match.scss`, `.match-results`). Below 37.5 rem every team is a card with labelled lines. From 56 rem it is a table with six columns: #, Team, Score, Rating, Color, and Players. In between, on tablets, six columns do not fit: the fixed columns once left 41 px for the players. So the table has five columns there, and the players stand on a line of their own under the team name, which runs to the card's edge. Each row is a CSS grid with the same tracks, the markup stays a table, and the "Players" header stays for screen readers. A team with nobody recorded has no second line (class `match-results__players--none`); the wide table shows a dash. Long team names and callsigns wrap inside their cell. `tests/e2e/match_show.spec.ts` checks at 640, 768, 1024, and 1280 px that no header or cell lets its content out, with the longest names the league allows, and that the columns line up.

A team's *current* rating is derived from the match history: `MatchResultRepository::findLatestRatingForTeam()` / `findLatestRatingsPerTeam()` return the latest `newRating` per team across **official** matches, falling back to the default rating. `findLatestRatingsPerTeam()` is plain SQL with a window function: DQL has none, and a subquery per result got slower with the square of the number of matches. The legacy denormalized `bzowl_team.score` column was dropped (migration `Version20260919090910`).

### MatchRatingService (`src/Service/MatchRatingService.php`)

The write side of the rating system (split from MatchService: that one assembles
view data and enters new matches, this one owns the rating rules). The EloCalculator stays a pure
function; the decision WHETHER a match is rated lives here, gated on
`MatchTypeEnum::isRated()`.

Player ratings ride the same replay pass (`rateParticipations()`): one mechanism
keeps both scopes consistent, so a match write can never leave team and player
chains disagreeing about where the replay starts. Participants are seeded from
their last rated participation before the window, exactly like teams.

- `applyRatings(MatchEntity, ?DateTimeImmutable $previousTimestamp)` -- rates a new
  or edited match (exactly 2 results), then replays the chain. Fun matches get
  null ratings, and so do matches of any other number of sides. A rated match that
  gets a third side loses the ratings it had. Callers snapshot the timestamp before the form mutates the
  entity; the replay starts at the earlier of old and new.
- `replayFrom(DateTimeImmutable)` -- recomputes every match at or after a point
  in time; the standalone entry point for deletions.
- `rates(MatchEntity)` (static) -- whether a match moves any rating: official, exactly two
  sides, and either two league teams or players on both sides. The replay and the notice
  after a deletion both ask it.
- `ratesTeams(MatchEntity)` (static) -- whether it moves the ratings of its teams: official,
  between exactly two league teams.

**Replay rule (product decision 2026-09):** a team's rating is derived from the
chain of its official matches, so editing or deleting a match in the middle of
the history invalidates every later rating — including teams that never faced
the edited match directly (A beats B, B plays C afterwards: C's match depends
on B's updated rating). Instead of tracking that graph, every write replays
the whole chain from the earliest affected timestamp onward, ordered by
`(timestamp, id)` (recording order breaks ties, mirroring the rating lookups).
Teams entering the window are seeded from their last official rating before it
(lazy, via `findLatestRatingForTeam()`), falling back to the default rating.
Correct by construction and cheap at league scale. Fun matches in the window
are skipped and their stale ratings cleared, so a type change to `fun` heals
the chain automatically. The replay only mutates entities in memory — the
caller flushes, keeping each write in a single transaction.

`app:rating:replay` (`src/Command/RatingReplayCommand.php`) exposes the full
chain replay as a console command: it recomputes every stored rating from the
earliest match (`MatchRepository::findFirst()`), so a league-rule change
(rounding, K-factor, divisor, duration, default rating) can be applied
retroactively to the recorded history.

### MatchTypeEnum (`src/Enum/MatchTypeEnum.php`)

String-backed (`official` / `fun`) — the backed values are stable storage
identifiers; renaming them is a data migration. `isRated()` is the single gate
every rating lookup and the replay rely on, so fun matches can never leak into
a team score.

### The search

The search above the list (`App\Dto\MatchSearch`, `templates/pages/match/_search.html.twig`) is a
plain GET form, folded behind "Search matches" until it is used. `team` finds a part of a team's
name, case and accents ignored (`App\Service\NameFolding`, shared with the player search);
`MatchService` picks the teams in PHP, so every database ignores them alike, and
`MatchRepository::createSearchQueryBuilder()` keeps the matches in which one of them took part.
With `against`, a second, different team must have taken part too. `map` is any name of a map:
`App\Service\PlayedMaps` knows each map once, read through the rules of "Two names for one map",
for the field and for the names the query looks for. An unknown map finds nothing and stays
chosen; without any known map there is no field. MySQL takes "ё" and "е", and all emoji, for the
same letter, so two maps that differ in nothing else are found together. `when` is
`last-12-months`, a year (`2013`), a month (`2013-01`, as the old website's links wrote it), or a
season (`fall-2026`, from the maps of its page), counted in UTC; anything else is ignored. A month
or a season stands in the field only while it is chosen. The years offered come from `MatchRepository::findYears()`. Page links
keep the search, and a year's result links its months.

## Matches reported by game servers

A game server reports a match through the match API. The contract is
[infrastructure/match-api.md](../infrastructure/match-api.md); the reasons behind it are
in [intent/match-api.md](../intent/match-api.md).

- `src/Controller/MatchApiController.php` -- the endpoints: check a lineup, report a match, and list
  the teams (`src/Service/MatchApiTeams.php`), so that the game can show them next to the players.
- `src/Service/MatchApiRequestParser.php` -- the only place that reads the JSON. The rules
  for a request that need nothing but the request live here, like the rules of a web page
  live in its form type. Rules that need the database stand in the two services below.
- `src/Service/MatchLineupService.php` -- which league team stands on each colour. A colour
  is a league team when all its players are members of the same team; otherwise the side is
  a plain colour without a team. A team that trains against itself in a fun match has plain
  colours, too.
- `src/Service/MatchReportService.php` -- stores a report like a match a referee entered,
  and rates it through `MatchRatingService::applyRatings()`. Nobody approves it. It refuses
  a report that is too old here, not in the parser: the teams are told about it, and they
  have to be found first.
- `src/Service/MatchApiRules.php` -- league rules of the API (`match_api.*` in
  `config/services.yaml`): the minimum duration of a match, from when a report counts as
  late (one day after the match), and from when it is refused (seven days).
- `src/Event/MatchReportedEvent.php`, `src/Event/MatchReportRejectedEvent.php` -- a report
  was stored, or refused for its age. A listener that fails changes neither.
- `src/Subscriber/MatchReportNotificationSubscriber.php` -- sends the league teams of the
  match a private message about a late or a refused report, from the user who enters the
  matches of game servers. It uses the rule of the message form for who can be written to
  ([messaging.md](messaging.md)).

The user who enters these matches has the BZID `match-api` and a disabled login, so it is
in no player list and cannot be written to. An admin who sets its status to active in the
user form makes it an ordinary account; there is no reason to.

### MatchReportEntity (`src/Entity/MatchReportEntity.php`, table: `bzowl_match_report`)

The receipt of a reported match.

| Field         | Type / Mapping                              | Notes                                        |
|---------------|---------------------------------------------|----------------------------------------------|
| reportId      | ASCII string(36), unique                    | The UUID the game server gave the match      |
| contentHash   | ASCII string(64)                            | SHA-256 of what the report said              |
| match         | OneToOne -> MatchEntity, nullable           | Null once the match was deleted (`ON DELETE SET NULL`) |
| server        | ManyToOne -> ServerEntity, nullable         | Which server sent the match                  |
| senderAddress | ASCII string(45), nullable                  | Where the request came from; not checked     |
| map           | string(100), nullable                       | As the server reported it; the match has the clean name |
| recording     | string(255), nullable                       | File name on the game server; null without a recording |
| receivedAt    | DateTimeImmutable, UTC instant              |                                              |

The receipt makes a report safe to send again: the same id with the same content returns
the stored match, the same id with other content is refused, and a report whose match was
deleted is not stored again. The unique `reportId` decides when two requests with the same
report arrive together.

A side reported as a plain colour is stored without a team; its messages and pages name the
colour. The match page names the recording for everyone, without a link: the operator of the
server has the file. It reads that one column only (`MatchReportRepository::recordingOf()`),
never the address of the sender.

## Controller routes

### MatchController (`src/Controller/MatchController.php`)

| Route name        | Method   | Path                   | Permission             |
|-------------------|----------|------------------------|------------------------|
| app_match_list    | GET      | /matches?page={n}&team=&against=&map=&when= | MATCH_VIEW |
| app_match_show    | GET      | /matches/{id}/show     | MATCH_VIEW (subject)   |
| app_match_create  | GET/POST | /matches/create        | MATCH_CREATE           |
| app_match_edit    | GET/POST | /matches/{id}/edit     | MATCH_EDIT (subject)   |
| app_match_delete  | GET/POST | /matches/{id}/delete   | MATCH_DELETE (subject) |
| app_match_deleted_notice | GET | /matches/deleted-notice?… | logged in    |

The create action pre-populates 2 empty `MatchResultEntity` entries and the form
offers the match type (radio, default `official`). Ratings are applied on create
and edit before flushing, and after a delete the chain is replayed — all three
paths go through `MatchRatingService`.

The page that asks first (`templates/pages/match/delete.html.twig`) shows the match as on
the match list and who entered it, then only what deleting this one does: the ratings line
where `MatchRatingService::rates()` holds, the season line for an official match of two or
more league teams; against a side without a team it names the ratings of the players only. A match without results is on no list, so its page says that and when it was
played. "Edit the match instead" is there for those who also hold MATCH_EDIT.

After a delete, the redirect to the list carries a signed hint (`_hash`, `at`,
`by`, `deleted`, `played`, `rated`), read before the match is removed: nothing in
the database records a deletion. The list loads the frame `match-deleted`
(`role="status"`) from `app_match_deleted_notice`, which tells only the one who
deleted, for 15 minutes: "Match #20 was deleted", when it was played, and that
later ratings were recalculated when `rated` (private, `no-store`;
`templates/pages/match/_deleted_notice.html.twig`). The page links of the list
leave the hint behind. The rule: `docs/design/daylight.md`, "Match list".

### MapController (`src/Controller/MapController.php`)

| Route name               | Methods  | Path                        | Access     |
|--------------------------|----------|-----------------------------|------------|
| app_map_list             | GET      | /matches/maps                       | MATCH_EDIT |
| app_map_count_as         | GET/POST | /matches/maps/count-as?map=hix-2026 | MATCH_EDIT |
| app_map_count_separately | POST     | /matches/maps/{id}/count-separately | MATCH_EDIT |

## Voter rules

### MatchVoter (`src/Security/MatchVoter.php`)

Uses `AnonVoterTrait` and `AdminVoterTrait`.

- **MATCH_VIEW**: granted via permission check (supports anonymous viewing).
- **MATCH_CREATE / MATCH_EDIT / MATCH_DELETE**: requires a logged-in user. Admins get full bypass. Otherwise the user must hold the specific permission: referees hold MATCH_CREATE and MATCH_EDIT, deleting a match is left to admins.
- The permission-based approach means referees (`ROLE_REFEREE`) can create and edit matches when they hold the corresponding `allow_match_*` permissions.

## Related files

- `src/Entity/MatchEntity.php`
- `src/Entity/MatchResultEntity.php`
- `src/Entity/MatchParticipationEntity.php`
- `src/Enum/MatchOutcomeEnum.php`
- `src/Enum/MatchTypeEnum.php`
- `src/Service/EloCalculator.php`
- `src/Service/EloParameters.php`
- `src/Service/MatchRanking.php`
- `src/Service/MatchRatingService.php`
- `src/Service/MatchService.php`
- `src/Command/RatingReplayCommand.php`
- `src/Repository/MatchRepository.php` (list query `createListQueryBuilder()`, replay window `findPlayedFrom()`, `findFirst()`)
- `src/Repository/MatchResultRepository.php`
- `src/Repository/MatchParticipationRepository.php` (player rating lookup `findLatestRatingForUser()`)
- `src/Controller/MatchController.php`
- `src/EntityListener/MatchEntityListener.php`
- `src/Security/MatchVoter.php`
- `src/Enum/PermissionEnum.php` (MATCH_VIEW, MATCH_CREATE, MATCH_EDIT, MATCH_DELETE)
- `src/Form/Type/MatchEditType.php`
- `src/Form/Type/MatchMapType.php`
- `src/Service/MapName.php`
- `src/Service/MapRules.php`, `src/Service/PlayedMaps.php`, `src/Service/MapService.php`, `src/Repository/MapAliasRepository.php`
- `src/Form/Type/MapCountAsType.php`, `templates/pages/map/`
- `src/Form/Type/MatchDeleteType.php`
- `src/Form/Type/MatchResultType.php`
- `src/Factory/MatchParticipationEntityFactory.php`
- `src/Controller/MatchApiController.php`
- `src/Entity/MatchReportEntity.php`
- `src/Service/MatchApiRequestParser.php`
- `src/Service/MatchLineupService.php`
- `src/Service/MatchReportService.php`
- `src/Service/MatchApiRules.php`

## See also

- [docs/domain/teams.md](teams.md) -- team ELO scores and match history affecting deletion
- [docs/domain/seasons.md](seasons.md) -- season standings count official matches via `MatchRanking`; the maps of a season
- [docs/domain/users.md](users.md) -- createdBy and lastModifiedBy point at users
- [docs/patterns/](../patterns/) -- service layer patterns
