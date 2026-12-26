# TODO

Open follow-ups that came out of design/code reviews and must not get lost.
Each item names the affected code so it can be picked up without re-reading the discussion.

> Not to be confused with the legacy `Documentation/TODO` (pre-Symfony era, read-only heritage).

## Match ranking / winner detection

Context: the match detail page (`/matches/{id}/show`) derives rank, winner(s) and draw state in
`MatchService::getViewData()` and ships them via `MatchViewData` / `MatchResultViewData`.
Decision so far: this is domain logic, **not** view logic (it already drives ELO ratings, has several
potential consumers, and contains interacting edge cases — ties, shared wins, draws).
See `docs/domain/matches.md` for the current semantics.

### Done

- [x] **Extract a single source of truth for "who won".** (2026-09)
  Implemented as `src/Service/MatchRanking.php` (`ranks()` / `isDraw()` / `winnerIndexes()`)
  for score lists, plus `src/Enum/MatchOutcomeEnum.php` (`fromScores()` / `score()`) as the
  pairwise counterpart consumed by `EloCalculator`. One rule set, no drift.
- [x] **Add a cross-check test between ranking and ELO.** (2026-09)
  `MatchRankingTest::testPairwiseOutcomeAndListViewAgreeOnDraws` pins "0.5 points ⇔ isDraw".
  A dedicated `tests/Service/EloCalculatorTest.php` exists now as well (there was none when
  this item was written).
- [x] **Add the classic 2-team draw as named test cases.** (2026-09)
  `[0, 0]`, `[2, 2]`, and `[-3, -3]` are covered by data providers in `MatchRankingTest`
  and `MatchServiceTest::provideTwoTeamDraws`.
- [x] **Close the n = 1 gap.** (2026-09)
  `MatchRanking::winnerIndexes()` returns `[]` for fewer than two teams, so `isWinner` and
  `winners` stay empty; pinned by `MatchServiceTest::testGetViewDataWithSingleResultHasNoWinner`.
- [x] **Use the ranks in the list view instead of computing them for nothing.** (2026-10)
  `MatchService::getListPage()` maps every match through `getViewData()`, and the match list now
  shows that standing: one table, a row group per match, one row per team by `rank`, winners
  marked, draws and unrated matches labelled, and the rating after each rated match. Pinned by
  the render tests in `MatchListPageTest`; design in `design/proposals/match-list/`.

### Open points

- [ ] **Document and confirm the draw semantics as a product decision.**
  Current rule: *draw = all teams share the same score*; if only the top teams are tied
  (e.g. `2 : 2 : −1`) it is a *shared win*, not a draw. This answers "who gets the points" in a
  league context but is a product choice, not a technical one — confirm with the league operators
  and keep the definition in `docs/domain/matches.md` in sync with the code.

- [ ] **Slim the match list query.**
  `MatchRepository::createListQueryBuilder()` still fetch-joins the participants and the users who
  entered and edited each match, which the list never shows. Only worth it if profiling shows a
  need: it costs about 20 ms in dev, and HTTP caching is planned.

- [ ] **Reuse the rule for team statistics instead of re-deriving it.**
  The legacy app (`web/CMS/classes/team.php`, `web/CMS/add-ons/teamSystem/teamList.php`) shows won / draw / lost counters per
  team. When `team/show` or the team list get these in the Symfony implementation, they must use
  `src/Service/MatchRanking.php` (which exists since 2026-09) — not a fresh Twig or SQL derivation
  (the legacy `web/CMS/classes/match.php` operator-precedence bug in the draw query is the
  cautionary example).

- [ ] **ELO for n > 2 teams.**
  `MatchRatingService::rateWindow()` skips matches unless exactly 2 teams are involved; the view and
  ranking already support n ≥ 2. Decision (2026-09): theory only for now — `MatchEditType`
  keeps `MAX_TEAMS = 2`. Revisit together with the bzion parity work below (pairwise,
  rank-based, …) before lifting the cap.

## Rating / game independence

Follow-ups from the 2026-09 review. Product decisions taken then: one game per installation
(no multi-game entity), BZFlag stays mandatory, ELO stays the rating system; game independence
is pursued at the configuration level, not by abstraction.

- [x] **Extract league parameters into configuration.** (2026-09)
  Delivered as `src/Service/EloParameters.php`, wired from the `elo.*` container parameters
  in `config/services.yaml`. The duration rule became a proportional formula
  (`minutes / fullScoreDuration`, default 30 min) instead of a discrete map — it reproduces
  the legacy reference points (20 min ⇒ 2/3, 15 min ⇒ 1/2) and is deliberately uncapped,
  so longer matches score more (product decision). Even very short matches keep a non-zero
  factor, so teams can see the match counted. The `TeamEntity::DEFAULT_SCORE` duplication
  was resolved with the `bzowl_team.score` column drop below.
- [x] **Drop the `bzowl_team.score` column.** (2026-09)
  Done: `migrations/Version20260919090910.php` drops the column; entity, `TeamEntityFactory`
  and `DemoDataStory` no longer know it. Note for test environments: the SQLite test DB is
  built via `doctrine:schema:create` (the migration chain targets MySQL) — see
  `docs/infrastructure/testing-guide.md`. Dev/prod databases get the drop via
  `doctrine:migrations:migrate` (operator action).
- [x] **Replay ratings after mid-history match edits.** (2026-09)
  Delivered as `src/Service/MatchRatingService.php` (rating write side split out of
  `MatchService`): every create/edit/delete replays the whole official chain from the
  earliest affected timestamp forward, ordered by `(timestamp, id)`, seeded lazily from
  the last official rating before the window. Correct by construction (cross-team
  propagation included) and cheap at league scale. Pinned by
  `tests/Service/MatchRatingServiceTest.php`.
- [x] **bzion parity: match types.** (2026-09, scoped to `official` / `fun`)
  `src/Enum/MatchTypeEnum.php` on `MatchEntity` (default `official`, so legacy rows stay
  valid); `MatchResultEntity.oldRating/newRating` are nullable and fun matches carry null
  ratings. Rating lookups filter official matches explicitly; switching a match to `fun`
  clears its ratings and the replay heals the chain. `special` was deliberately deferred —
  adding it is one enum case plus the form/UI labels. Other bzion features (player ELO,
  seasons, mixed teams, server match-report API, maps) stay out of scope until explicitly
  prioritised. Player ELO and seasons have since been built (seasons as calendar quarters,
  see `docs/domain/seasons.md`). Migration: `migrations/Version20260919120000.php` (operator action on
  dev/prod).
- [ ] **Introduce `RatingCalculatorInterface` only when a second rating system exists.**
  Deliberately not done in 2026-09: one consumer + one implementation = speculative
  abstraction. The seam is kept interface-shaped (pure calculator, no Doctrine); if a second
  system appears, extract the interface then (optionally with a `RatingResult` VO replacing
  the `array{ratingA, ratingB, change}` shape).
- [x] **Test-only login path for E2E tests.** (2026-09)
  Decided for a dedicated second authenticator instead of mocking `BzbbApiService` (the
  authenticator already has PHPUnit coverage; the E2E focus is the GUI, not the BZBB
  protocol). Delivered as `src/Security/TestLoginAuthenticator.php` with route
  `/login/test/{username}`, fenced in three layers: the route lives in
  `config/routes/test_login.yaml` under `when@dev`/`when@test` — production does not even
  load it (router 404); `supports()` additionally requires `APP_TEST_LOGIN=1` (default `0`
  in `.env`, on in `.env.test`/`.env.docker`) and rejects `prod` unconditionally; and
  unknown users fail instead of being created (no implicit rows). Pinned by
  `tests/Security/TestLoginAuthenticatorTest.php` and `tests/Application/TestLoginPageTest.php`
  (which also proves the route is absent from the prod router). E2E personas
  (`referee`, `player`, `player2`, mutation-dedicated `teamleader`) live in
  `DefaultUsersStory`; `tests/e2e/helpers/auth.ts` provides `loginAs()`. Note: an E2E
  instance running `APP_ENV=test` (the TODO's literal option) was deliberately deferred —
  the dev docker stack is the E2E target, and the `when@` + flag fence reaches the same
  safety without extra infrastructure.

- [x] **Show the ELO rating change on the match page.** (2026-09)
  Shipped as the refined after-state column (option H as refined by the state map
  `var/mockups/sketch-l-state-map.svg`), mobile first: a "Rating" column between Score and
  Color in `templates/pages/match/_match.html.twig` — bold after-state value over a muted
  "+25 · from 1200" subline (`match.label.rating_change`), direction carried by the sign
  (explicit plus / real minus), never by color. Zero change stays explicit but muted
  ("±0 · from 1200", `.rating-cell--zero`); rated-but-data-less legacy rows get a muted
  dash; unrated (fun) matches omit the column entirely. The "Fun match" badge lives next to
  the outcome label in the summary card (the match identity — its old spot in the results
  card header was a camouflage pill users could not find; `badge--info` became a hairline
  outline pill in `_messages.scss`, which also lifts the list page). `MatchResultViewData`
  carries `oldRating`/`newRating` and derives `ratingChange()`;
  `MatchService::getViewData()` maps both. Terminology decided: shared key
  `common.label.rating` = "Rating" (not "Ranking"/"ELO") — also adopted by the team pages,
  which previously labelled the current rating "Score" (`match.label.score` stays reserved
  for match points). `DemoDataStory` fixture matches now pin a 30-minute duration
  (= fullScoreDuration, factor 1) so the E2E deltas are deterministic (±25 win, ±0 draw), plus
  a "Fun Team A/B" fixture for the unrated state; note the plain purger trips over the
  self-referencing `bzowl_message.parent_id` FK — use `make db-reset`, not `fixtures-load`.
  Pinned by `MatchServiceTest`, `MatchShowPageTest` (rated / uneven-draw / zero / fun-omitted
  / legacy-dash states) and `match_show.spec.ts` (including badge-position and official-is-clean
  pins); styles in `assets/styles/pages/match.scss`; documented in `docs/domain/matches.md`.
  Design exploration artifacts: `var/mockups/rating-change-mockup.mjs` (options A–F),
  `var/mockups/rating-h-refined-mockup.mjs` (approved design, all states) and
  `var/mockups/rating-h-verify.mjs` (post-implementation shots of the real pages).

### Minor / UI

- [x] **Reword the draw label.** (2026-09)
  `match.label.all_teams_level` ("All teams level") became `match.label.scores_level`
  ("Scores level"): the phrase describes the scoreline, not team strength, so it stays
  accurate when ELO moves unequally after a draw — and no count/plural variant is needed.
  Pinned by `MatchShowPageTest` (3-team draw) and `match_show.spec.ts` (2-team fixture).
- [x] **Show times in the viewer's time zone.** (2026-09)
  Was: time display intentionally UTC, with the `<time datetime="…">` attribute as the hook for
  a client-side conversion. Done for every date on the site, not only the match page: templates
  write UTC through `time_tag()` (`src/Twig/Extension/DateTimeExtension.php`,
  `src/Service/DateTimeFormatter.php`), so the HTML stays the same for every visitor (cacheable);
  `assets/controllers/when_controller.js` shows it in the profile zone of a logged-in player,
  else the browser's, with the UTC time in a tooltip on hover or tap. Every clock time carries
  its zone as UTC±n; the footer names the page's zone; the match form stays UTC and says so.
  Rules in `docs/patterns/add-twig-template.md` ("Dates and times"). Pinned by
  `DateTimeFormatterTest`, `TemplateDateUsageTest`, `LayoutTimezoneTest`, `MatchEditTypeTest`,
  `ServerListPageTest`, and `tests/e2e/local_time.spec.ts` (day boundaries, daylight-saving
  switches, and no clock time without its zone in Berlin, New York, and UTC).
- [x] The E2E test `tests/e2e/match_show.spec.ts` only exercises the draw branch if the fixture
  match happens to be a draw; consider a dedicated fixture match with a draw score. (2026-09)
  Done: `DemoDataStory` seeds `Draw Team A/B` (5:5, no editor) and `Win Team A/B` (7:2, with
  editor); the spec opens both by team name and pins every summary/table branch deterministically.

## Seasons

Follow-ups from building seasons as calendar quarters (`docs/domain/seasons.md`).

- [ ] **Maps in the season figures.** Once matches record their map, add "most played maps"
  as another block next to the season figures in `templates/pages/season/show.html.twig`.
- [x] **Player activity outside a season.** (2026-10) The player list and profile show the
  activity of the last 45 days (the team window), the profile also the matches played;
  no all-time score, which would mostly rank veterans.

## Match API for game servers

Follow-ups from specifying the match API (`docs/intent/match-api.md`,
`docs/infrastructure/match-api.md`). What is built and what is missing stands in the
specification, under "Implementation Status".

- [ ] **Try the plugin on a server of a league.** So far it played on a test server only
  (`make trial-plugin`). Needs an operator, and a token for their server.
- [ ] **Team names for the game server.** The plugin from before the match API shows a player's
  league team next to their name in the game. The match API has no address for that, so the new
  plugin cannot. Needs an addition to the specification, which the project owner decides.
- [ ] **Show the map and the recording on the match page.** A game server can report both;
  the website stores them with the receipt of the report and shows neither yet. The page has
  to cope with matches that have neither: every match from before the API has no recording,
  and an operator may have switched recording off. Needs a design first.

## Messaging

- [ ] **E-mail for private messages.** Not started. The rules it has to keep are decided and
  stand in `docs/domain/messaging.md` ("Planned: e-mail for private messages"): active
  accounts only, a setting to switch it off, and several messages bundled into one e-mail.
- [ ] **Links in private messages.** The text of a message is shown as plain text, so an
  address in it cannot be clicked. That shows in the messages the website sends itself: a
  late match report ends with the address of the match
  (`src/Subscriber/MatchReportNotificationSubscriber.php`). Decided in principle on
  2026-10-11: addresses become links. Proposed and still to confirm: only addresses of this
  website, so a player cannot place a link to another site that looks like part of the
  league's. Needs a message with an address in the demo data, the link style in the design
  system for every theme, and a design for phone and desktop first.
