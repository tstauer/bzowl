# Changelog

All notable changes to BZOWL are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

When cutting a release, rename `[Unreleased]` below to the version and date
(e.g. `## [2.0.0] - 2026-MM-DD`) and start a fresh `## [Unreleased]` section above it.

## [Unreleased]

Major version bump: BZOWL 2.0 is a complete reimplementation of the bz-owl 1.x
codebase on a modern stack. The legacy PHP 5.3 / Smarty / custom-CMS code remains
read-only under `web/` during the transition.

### Added
- The match page shows the server, the map, and the name of the recording on the game server, when
  they are known. Referees enter or correct the server and the map in the match form: its list
  offers the maps of earlier matches, and "Another map…" takes a new name. Reports of game servers
  fill both in. The columns `bzowl_match.map` and `bzowl_match.server_id` are new; run the database
  migrations with this update.
- The page of a season lists the most played maps, with their official and fun matches. Two names that
  count as one map are counted together; a season without any known map has no such list.
- The match list can be searched by map, together with teams and time. The maps of a season lead to
  their matches of that season, and the latest results on the home page name the map of each match.
- "Maps" in the account menu of referees and admins: one name of a map can count as another, such
  as "hix-2026" as "hix", for all matches so far and to come. "Count separately" takes it back. The
  table `bzowl_map_alias` is new; run the database migrations with this update.
- A plugin for BZFlag servers that plays league matches and reports them through the match API.
  It keeps a report until the website has confirmed it, starts a fun match also when the website
  does not answer, and shows the league team next to each player (new: `GET /api/v1/teams`). A server
  for practice can switch the reports off, and one that changes its maps can take the name of the map
  from a file. For operators: `gameserver/leagueMatches/README.md`.
- The match API has a log of its own in production, `var/log/prod.match_api-<date>.log`: matches
  that were stored, requests that were refused with the server and the reasons, and wrong tokens.
- Game servers with the plugin from before the match API can report matches: their operator puts a
  token into the address of the website, and players read in the chat what became of the match. Off
  by default (`match_api.v0.enabled`). `app:server:token --prepare` makes tokens before a league
  moves here. See `docs/infrastructure/match-api-v0.md`.
- `app:import:bzion` and `app:import:bz-owl` take over the data of an old website's database into an
  empty website, all of it or nothing: players, teams, matches with their maps, private messages,
  bans, news, pages, servers, and pictures. Each tries first, reports what it found, changed, and
  left out, and asks before it writes. See `docs/operations/import.md`.
- Old links with a number, such as `/Players/?profile=12` or `/teams/12/name`, lead to the player,
  the team, or the match.
- A side of a match can be without a league team and is named after its color: "Red", with its
  dot and no link. Referees choose "No league team" and a color in the match form. An official
  match needs at least one league team; a fun match can be color against color. A team against
  a color rates only the players, and only with players on both sides; it is in no season
  standings, and the team page names it as not counted. A new match starts on "Choose a team"
  instead of the first team of the list, so a forgotten field is noticed. Game servers can
  report such a side as well. A team can no longer be named after a color of the game ("Red",
  "Green", "Blue", "Purple", "Rogue") or "No league team". The column
  `bzowl_match_result.team_id` may be empty now; run the database migrations with this update.
- Admins add, rename, and delete the league's own pages on the overview "Pages". A page has a
  name and an address; an address that belongs to another page or a part of the website is
  refused. "Rules" and "FAQ" can be renamed, but keep their address and cannot be deleted.
  Deleting a page is final and asks first.
- Admins read older versions of a text under its edit form ("Older versions"), compare them with
  the current text, and bring one back. A version from the old website can be read and copied from.
- Admins edit the league's own texts in the app, in Markdown with a preview: the welcome text
  on the home page ("Edit welcome text"), the rules, the FAQ, and the pages of the old website
  ("Edit" on each). "Pages" in the account menu lists them all, with who changed them and when.
  "Rules" and "FAQ" always exist, and the footer of every page links the pages that have a text.
  When two admins edit the same page, the second one sees the other text before replacing it.
  A text of the old website stays until an admin writes it anew. Every saved text is kept in
  the new table `bzowl_static_page_version`; run the database migrations with this update.
- A match can have more than two teams in the form: "Add a team" adds one, and from three
  teams on "Remove team 2" takes one out again, on new and on edited matches. Before, a
  match of three or four teams that a game server had reported could not even be corrected.
  The official card says what such a match counts toward: the season standings, not the
  ratings. A rated match that gets a third team loses its ratings, and later ratings are
  counted again. There is no limit unless a league sets `match.max_teams`.
- Admins can ban a player from league matches, with a public reason and an end (1 week,
  2 weeks, 1 month, 3 months, a last day, or none), and lift the ban early. A game server
  refuses a line-up with a banned player and says why. The player can still log in, stays
  on their team, and gets a private message from the admin. Their page shows the ban to
  everyone, signed by the League Council; admins see every ban with the names. The new
  list `/bans` shows bans until 12 months after they ended, then the announcements of the
  old page "Bans" (`/Bans/` leads there). The permission `allow_user_ban` comes with the
  admin group, so admins log in again once after the update.
- The migration takes over the old statuses "login disabled" (login disabled) and
  "banned" (an active account with a ban without an end); before, they stopped it.
- The migrated pages of the old website (rules, FAQ) open at their old addresses; before,
  they were "not found", and the old home text replaced the new home page. Now that text
  stands at the top of it, in place of the welcome sentence. The old lists `/Teams/`,
  `/Matches/`, `/News/`, `/PM/`, and `/Online/` lead to the new ones.
- The match list can be searched: a part of a team's name, optionally a second team it played
  against (in a match of any number of teams), and when: the last 12 months, a year with
  links to its months, or a month as the old website's addresses wrote it (`?when=2013-01`).
  The search waits behind "Search matches", and the result has an address to share.
- The player list can be searched again: a part of the callsign or of the team's name, or a
  whole BZID, for all players, those on a team, or those without one. Case and accents do
  not matter ("lokke" finds "Løkke"), and no `*` is needed. Sorting stays within the result,
  and the result has an address to share. The search waits behind "Search players", so the
  list comes first.
- The page that asks before a match is deleted names the match ("Delete match #20?") and says
  what happens: the match leaves the lists and cannot be restored. Where it counted, ratings
  and the standings of its season are counted again. The match stands above the
  question, as on the match list, with who entered it; before, it stood below the button.
  Where only a detail is wrong, a link leads to editing the match.
- After deleting a match, the match list tells the admin who deleted it which match it was:
  "Match #20 was deleted. It was played on Sat 26 Sep, 19:30 UTC.", and for a rated match
  "The ratings of all later matches were recalculated." Only the one who deleted it sees it,
  for 15 minutes; page links and Back leave it behind (a reload within those minutes shows it
  again), and the list itself stays the same for everybody.
- After "Invite to Team", the player's page follows the invitation, which is made in the
  background: "Sending the invitation to blinkfast for Leffler-Stark…" with a spinner, then
  "blinkfast was invited to Leffler-Stark" with the expiry date and the message linked. After
  2 minutes an amber note says it takes longer, with "Check again"; a refusal says why in red
  (the team was deactivated, the player's account is no longer active, you left the team or
  may no longer invite). The page checks by itself, only while the tab is visible, and screen
  readers hear only changes. "Invite to Team" is hidden meanwhile. Only the one who invited
  sees it, for 15 minutes; the page itself stays the same for everybody. In forced colours
  every spinner keeps a grey track and a dark arc.
- After removing a member, the team page says so under its head: "vhackett was removed from
  Treutel-Olson. We sent vhackett a private message in your name. Removed by mistake? Invite
  them again.", the player and the message linked, and screen readers hear it. Only the one
  who removed them sees it, and only for 15 minutes; the page itself stays the same for
  everybody.
- A pressed button says what is happening while its form is on its way: after half a
  second "Deleting…", "Saving…", "Sending…" and so on, for everyone, with a small spinner
  before the word only when motion is allowed. The button keeps its colour, its width and
  the focus, and screen readers hear the word once while the button keeps its name. While
  one form is on its way, no other form on the page can be sent. After 8 seconds a quiet
  line says the website is still being waited for; with no answer after 30 seconds, or
  without a connection, the button is free again and a line with an amber warning symbol
  says so, in every theme in its own amber (forms with fields add that everything entered
  is still there). Turbo's progress bar stays hidden while a
  form is sent. Every submit button is written with `components/submit_button.html.twig`;
  the reactivate form's button moved from its form type into the template.
- An account menu behind the avatar at the end of the header, in every theme and on every
  width: it says who is signed in and leads to My profile, My team (only on an active team),
  Team invitations (always, also with none open) and Log out. It replaces the greeting and
  Logout link in the navigation. Escape, a click outside or focus leaving closes it; on
  phones, opening the menu sheet closes it too.
- Web addresses in a private message are links. One to this site opens in the same tab;
  one to another site carries the external symbol, tells screen readers that it opens a new
  tab, and does. A long address wraps instead of widening the page. Folder snippets and the
  quoted original in a reply stay plain text.
- Sorting the team page's match list shows at once: at a tap on No. or Played, the heading
  takes the arrow, the line above the table names the new order, and a small spinner sits
  beside the arrow (none with reduced motion); the rows stay until the sorted list
  arrives. Two taps on the same heading within half a second count as one, and the list
  always ends in the order of the last tap, never a late answer to an earlier one. Once
  the list is in, focus is back on the tapped heading and screen readers hear the order
  once ("Sorted: most recently played first."). Back returns to the earlier order; without
  a connection or on a server error the heading turns back to the order of the rows. The
  line above the table now names the order shown in all four orders; it used to say
  "Newest entry first" in every order. Without JavaScript the headings stay links. The
  `sortable-list` Stimulus controller and `templates/components/match_sort.html.twig` are
  meant for the player page's list too.
- Wide tables work by keyboard: a table wider than its box becomes a tab stop named by its
  caption while it is wide, so the arrow keys scroll it, with the site's focus ring; a
  shadow at a side shows where more of it is hidden. Tables that fit are no tab stop.
  Confirmation pages give their tables a hidden caption. Safari needs this most: it does
  not let Tab reach scroll boxes on its own.
- Record pie on the team page's statistics: won, drawn, and lost of
  the official two-team matches as a pie beside the numbers, with each outcome's share
  under its count and a swatch as legend. Colours per theme (won and lost in the rating
  gain and fall colours, never red), checked for 3:1 and for colour vision deficiency.
  Pointing at or tapping a slice or a number links them; the pie draws in once when it
  scrolls into view, never with reduced motion, and is complete without JavaScript.
- Home page with data: a short welcome with "Browse teams" instead of the hero; the newest
  news entry in full with its formatting (paragraphs, lists, links, images), followed by
  the next ones only while they are at most 14 days old (three at most), with headings in
  the text moved below the entry title; and "Latest results", the four most recently
  entered matches in the match-list table, newest entry first. A match entered more than
  7 days after it ended says "Entered N days after the match". Signed-in players also get "Your team", loaded
  lazily: rating and place, won, drawn, and lost over official two-team matches as
  numbers (the pie stays on the team page), the rating line (SVG in four sizes, so its
  labels stay readable on every screen, with a sentence as text alternative), and the last
  three matches; their
  team is marked in "Latest results". Loading, error ("Try again"), offline, and no-JavaScript
  states come from a reusable `live_frame` Stimulus controller. Online now and Top teams
  follow later.
- Match API for game servers: a game server asks before a match which league team stands
  on each colour, and reports the match afterwards as JSON. Each server has its own token.
  A reported match is stored and rated at once; the same report sent twice is stored once.
  Specification in `docs/infrastructure/match-api.md`, reasons in `docs/intent/match-api.md`.
  Not built yet: creating a token in the website (console command `app:server:token` for
  now), and a side without a league team in a stored match.
- Match API: a match reported more than a day after it ended is stored, and its teams get a
  private message, because a report this late is suspicious. More than seven days after it
  ended, the report is refused, and the teams are told as well.
- The end-to-end tests for the match list, the match page, and for text contrast in every
  theme also run in Firefox (Playwright project `firefox`), after a scrollbar and an
  overflowing cell showed up only there.
- Per-object authorization via Symfony security voters (`src/Security/`).
- Async processing via Symfony Messenger with the Doctrine transport
  (`src/Message/`, `src/MessageHandler/`).
- Domain events and subscribers for the team-invitation lifecycle
  (`src/Event/`, `src/Subscriber/`).
- Asset Mapper + Stimulus + Turbo frontend pipeline (no Webpack, no npm for the
  application itself; npm is used only for Playwright in its own container).
- Flysystem-backed file storage for user and team avatars
  (`config/packages/flysystem.yaml`).
- Content Security Policy enforcement via Nelmio Security Bundle.
- PHPUnit + Playwright test coverage and Zenstruck Foundry fixtures
  (`src/Factory/`, `src/Story/`, `tests/`).
- Docker-based local development setup driven by `make` targets and
  `docker compose`.
- Project documentation aimed at AI coding agents under `docs/`
  (see `AGENTS.md`, `docs/INDEX.md`, `docs/CONSTRAINTS.md`,
  `docs/GLOSSARY.md`).
- Internal messaging system with threading (`src/Entity/MessageEntity.php`,
  `src/Service/MessageService.php`).
- Static-page CMS with dynamic routing (`src/Entity/StaticPagesEntity.php`).
- `MatchRanking` service and `MatchOutcomeEnum` as the single shared source of
  truth for win/draw/rank rules, consumed by both the match views and the ELO
  calculator (`src/Service/MatchRanking.php`, `src/Enum/MatchOutcomeEnum.php`).
- League rules for the ELO rating system (default rating, K-factor, rating
  divisor, full-score duration) are configurable via container parameters in
  `config/services.yaml` (`src/Service/EloParameters.php`). The rating change
  scales proportionally with the match duration instead of a hard-coded
  20-minute rule, and longer matches deliberately score more.
- Test-only login path for the Playwright E2E suite
  (`/login/test/{username}`, `src/Security/TestLoginAuthenticator.php`):
  fenced in three layers — the route is only imported in dev/test
  (`config/routes/test_login.yaml`), `supports()` additionally requires the
  explicit `APP_TEST_LOGIN` flag and rejects `prod` unconditionally, and
  unknown users fail instead of being created. A PHPUnit test proves the
  route is absent from the production router.
- E2E personas in the fixtures (`referee`, `player`, `player2`, plus the
  mutation-dedicated `teamleader` in `src/Story/DefaultUsersStory.php`) with a
  Playwright `loginAs()` helper (`tests/e2e/helpers/auth.ts`), enabling E2E
  coverage of the permission-gated GUI: private messaging (send + read round
  trip), team creation, match recording as a referee, and server
  administration as admin — plus the guarantee that plain players never see
  admin controls. Every mutating spec cleans up after itself so the suite
  stays repeatable against the persistent dev database.
- Automated WCAG-AA text-contrast checks per theme and surface
  (`tests/e2e/theme_contrast.spec.ts`, axe-core, dev-only dependency in the
  Playwright container), and theme screenshots now cover permission-gated
  pages and the match detail page by logging in as a persona
  (`tests/e2e/tools/theme-shots.mjs`; a `*` wildcard resolves the
  fixture-dependent match id from the list page, so detail pages are
  discovered, never hardcoded).
- `app:maintenance` console command deletes private messages for good once nobody holds them
  any more: every recipient deleted their copy, and no remaining message answers them
  (`src/Command/MaintenanceCommand.php`). Nothing runs it on a schedule; an operator does.
- `app:rating:replay` console command recomputes all stored team ratings
  from the match history (`src/Command/RatingReplayCommand.php`) — the entry
  point for applying a league-rule change retroactively to recorded matches.
- Individual player ratings alongside the team rating: every recorded match
  participant is rated against the opposing side's average player rating,
  sharing the ELO rule set and the replay mechanism with the team rating
  (`src/Entity/MatchParticipationEntity.php`, `src/Service/MatchRatingService.php`,
  `src/Repository/MatchParticipationRepository.php`). Participation stays
  best-effort (optional per result); a match without participants on both
  sides is skipped for players. The former attributeless join table
  `bzowl_match_result_participant` becomes the `bzowl_match_participation`
  entity carrying per-player old/new ratings.
- `make theme-shots` captures every theme on two viewport tiers now: `desktop/`
  (the `xl` step from `assets/styles/utilities/_breakpoints.scss`) and `mobile/`
  (an emulated iPhone 14 — `isMobile`/`hasTouch`, so hover-gated styles stay
  off and the burger nav shows), one directory per tier under
  `var/theme-shots/` with per-tier composites, tiers selectable via
  `THEME_SHOTS_VIEWPORTS`. The tool fails loudly when a tier width would
  leave its breakpoint range (mobile < `md`, desktop ≥ `md`)
  (`tests/e2e/tools/theme-shots.mjs`).
- **Daylight** theme (`daylight`): ultramarine header band, tangerine calls to
  action, Atkinson Hyperlegible Next/Mono (self-hosted in `assets/fonts/`, SIL
  OFL 1.1). Below `lg` the main navigation becomes a bottom tab bar with the
  primary entries plus a "Menu" sheet; login is a header button
  (`assets/styles/themes/_daylight.scss`; rules in `docs/design/daylight.md`,
  reference mockup in `design/`).
  Body text is 17px (18px from `md`) at 1.6 line height, tables have no
  stripes, reading text stops at 65 characters, "Winner" is a tangerine badge
  and rating changes carry arrow, sign, and colour. Templates expose the hooks
  for it (`.match-summary__outcome`, `.rating-cell--up`/`--down`).
- News entries render their lists with bullets again (`.user-content` on the
  news list and detail); "Online now" drops its count badge when nobody is
  online.
- Optional theme hooks in the layout, hidden by default so existing themes are
  unchanged: wordmark (`.site-brand`), header actions (`.site-header__actions`),
  nav icons (`.nav__icon`, `menu_item(..., icon)`), primary nav entries
  (`.nav__item--primary`) and a visible toggle label (`.nav__toggle-label`).
- The player list is paginated (50 per page) with a reusable page navigation
  (`src/Dto/PaginationViewData.php`, `templates/components/pagination.html.twig`);
  on phones it shows Previous · current page · Next.
- "Online now" on the player list: logged-in players whose browser sent a passive
  presence heartbeat (Beacon API, only while the tab is visible) within the last
  three minutes; new table `bzowl_user_presence` (migration
  `Version20260927151446`), endpoint `POST /presence`
  (`assets/controllers/presence_controller.js`, `src/Controller/PresenceController.php`).
- Team match scores are validated as non-negative (`MatchResultType`); the
  fixtures no longer generate negative scores.
- Home page shows a fixed welcome hero (`home.hero.*` translations) until the
  CMS gets editable blocks.
- Theme screenshots include the single-message view (`player@/messages/*/show`,
  fixture conversation in the `player` inbox).
- Opening a message marks the viewer's own copy as read, and the Inbox folder
  shows the unread count (`MessageService::markAsRead()`,
  `MessageRecipientRepository::countUnreadInbox()`). Badges read
  `--badge-primary-bg`, so themes with a vivid primary (6x7, fabulous) keep
  their text at AA.
- Detail pages (match, team, player, news, message) show a breadcrumb instead of
  the "← Back to …" buttons (`templates/components/breadcrumb.html.twig`), and
  their actions sit beside the title (`.has-page-actions`/`.page-actions`):
  editing is the primary button unless joining or inviting is the page's main
  action, delete is a filled danger button with a trash icon
  (`templates/components/delete_button.html.twig`). Pattern documented in
  `docs/patterns/add-twig-template.md`. The line above the match title now
  reads type · date and time (UTC) · duration; the match number moved into the
  breadcrumb.
- Dates and times in the viewer's time zone: the profile zone of a logged-in
  player, else the browser's. Pages still carry UTC, so the HTML is the same for
  every visitor; the browser converts it and keeps the UTC time one hover or tap
  away (`time_tag()`, `src/Service/DateTimeFormatter.php`,
  `assets/controllers/when_controller.js`). Every clock time carries its zone as
  UTC±n, every date is day first, and the footer names the page's zone. The
  invitation email writes its expiry in the recipient's zone.
- Picker for players and teams: chips plus a search field instead of a long
  multi-select list. Suggestions come from the server while typing (exact name
  first, then names that start with the text, then the rest). Message recipients
  are one "To" field for players and teams, suggested in two groups; the page no
  longer carries every player of
  the league (`symfony/ux-autocomplete`, `src/Form/Type/RecipientAutocompleteType.php`,
  `assets/picker.js`, `assets/styles/components/_picker.scss`).
- "Send message" on a player page and "Message the team" on a team page open the
  message form with that recipient chosen (`/messages/create?user=…`, `?team=…`).
  A reply shows the original message folded above the form, and a message needs
  at least one recipient. Nobody can address a message to themselves or to a team
  without members (it would reach nobody); a reply leaves both out.
- Every match records who entered it and when (`MatchEntity::$createdBy`,
  `$createdAt`). Both are set once and survive every edit, so a match entered
  long after it was played stays visible. The match page says "Entered by …" and
  adds "Last modified by …" only after a correction; the rating replay that
  follows a correction no longer marks later matches as modified. Existing
  matches take their last change as their entry (migration
  `Version20261003114450`). Legacy matches never recorded when they were
  entered, so they get the end of the match as their entry time (migration
  `Version20261003180442`).
- A "Skip to content" link is the first stop for keyboard users: it shows
  while focused and jumps past the header to the page content.
- A team's rating shows the league's rank image next to the number, one image per
  100 points (`templates/components/rating.html.twig`). The images are redrawn as
  SVG (`assets/images/ranks/*.svg`), so they stay sharp at any size; the original
  PNGs remain beside them. Each theme can colour them through `--color-rank`
  (Daylight: ink). A team without an official match shows the starting rating
  and its image.
- Seasons: every calendar quarter is a season (Winter, Spring, Summer, Fall in league
  time, UTC), so admins have nothing to set up. "Seasons" in the menu shows the running
  season, the past seasons with their winners, and a page per season
  (`/seasons/summer-2026`): team standings from official matches (win 4, draw 2, loss 1
  by default, `season.points.*` in `config/services.yaml`; equal teams share a position),
  each team's rating at the season end, the season's match and team counts, and the most
  active players by activity score. Standings and players stay real tables on phones; the
  columns that do not fit move into a second line. Everything is computed from the
  matches, so late or corrected results count at once. New permission `SEASON_VIEW`
  (anonymous visitors and every group); players get it with their next login
  (`docs/domain/seasons.md`).
- Team activity and the season's player activity share one rule: one point per
  15 minutes of match time (`src/Service/ActivityScore.php`). The player list and the
  profile show each player's activity of the last 45 days, the window team activity
  uses; the profile also shows how many matches the player was recorded in.

### Changed
- On a phone the buttons of the league's own pages, a match, a team, and a news entry stand 16 px
  below the title, as on the lists (before: 12 px).
- The news on the home page stand 32 px below the welcome, as the other parts from each other. The
  small buttons in the list of servers and in two notices are at least 44 px high in every theme, as
  the other small buttons.
- "Check again", beside an invitation that takes longer, says "Checking…" after a press. Nothing
  showed that the press arrived.
- A search that gets no answer says "No answer from the website. Try again." It warned that it might
  have worked, as the forms do that store something.
- Screen readers hear the title of the page after a link, Back, or a form. They heard nothing.
- "Online now" gives the silence of a game server in minutes, hours, or days ("no answer for 5 h"),
  and a server that never answered reads "no answer yet". It said "no answer for 29980212 min".
- Screen readers hear which rows came after a page link in the matches of a team or a player, "No
  player matches …" in the player and team fields, the names of the groups there, and which section
  of the menu a page belongs to. After such a page link the new rows start on the screen.
- The player and team fields say "Could not load the names. Type again to retry." when a search got
  no answer. They said that nobody matches.
- Saving a match without a change keeps the seconds a game server reported and names no editor.
- "The link could not be sent" on the e-mail page names the address it means.
- A notice that cannot be loaded leaves no "Content missing" on the team page and the match list.
- Long callsigns break at their seams on "Bans", in pending invitations, and in a player's bans.
- A new press takes away the warning under another button of the page, and inviting a player says
  that the note is kept when no answer came.
- Season standings: wins, draws, and losses stand apart on tablets held sideways, too.
- Daylight: server names are bold, "Log in" turns white under the mouse in narrow windows too, and
  the links to other seasons get darker. "Never" is grey in the lists of players and servers.
- Forms are checked by the website alone: every problem shows at once, at its field and in the words
  of the website. Creating a team, editing a team or a profile, messages, news, and servers showed
  the browser's own bubble, one field at a time. Messages name the fix ("Use 0 or more.", "Enter the
  host.").
- An emptied date in the match form, a score too large to store, a ban until the last day of the
  year 9999, and a message too long to store are refused at their field. They ended on an error
  page, and what was typed was lost.
- After a refused form the summary is on the screen also where it stands far down (banning a player,
  pages that ask first), and so is the line "No answer from the website."
- The title trail over a player's edit, delete, and ban pages showed `<wbr>` inside names such as
  "hyatt.jamison".
- Long web addresses in news and in the preview of a team's text no longer make the page scroll
  sideways on phones, and a long name of a season's winner is no longer cut off.
- The page of a team or a player without a match: even boxes, "Last match: none yet" in grey, and no
  line about a list that is not there.
- Daylight: links in the title trail and the footer get darker under the mouse, "Log in" turns white,
  and the "Rating after" and "Activity" numbers use the font of the other numbers.
- Tables in written texts (pages, news, descriptions) have room between their columns, headings
  that start with their column, and thin lines between the rows. The cells used to touch. A
  column can be aligned: "|---:|" puts numbers to the right, ":---:" centres. Texts saved before
  get that with their next change.
- The news form calls its fields "Text" and "Author" (before: "Raw content" and "Author override")
  and says whose name shows without an author.
- Editing a team or a profile without a picture offers "Add a picture", and no longer to remove the
  picture that is not there.
- Banning a player without a team no longer says that they stay on their team.
- Daylight: the tab bar is not printed, fields darken their line under the mouse, and the box of
  the preview fills its frame on tablets.
- Team and player pages: on tablets held upright both dates of a match stand on two lines, the
  date above the clock with its zone. Before, a date with a year or a zone such as "UTC+5:30" made
  the list wider than its box, so it scrolled sideways, and "Entered" broke inside its date. Where
  room is short, a date with a clock now breaks between the date and the clock only, on every page.
  In every theme. In the other themes than Daylight the columns stand a little closer there, so that
  a date with a year fits in Verdana too.
- The footer has 24 px of room above and below what it says, in every theme (before: 16 px). The
  links "Rules" and "FAQ" no longer stand lower than that because of their touch target.
- Form fields have a clear frame in nine themes where it was faint, in Dark hardly to be seen; the
  arrow of a select is lighter in Dark. The field in use has a line around it in every theme;
  Daylight had one. In Simple orange, Cream and Blossom that line has the text's colour:
  the old one was too close to the red of an error.
- Buttons show a line around them when reached by keyboard. In nine themes they had none. Links,
  buttons and fields have the same line within a theme, clear to see on every page.
- The field for a match's players searches from the first letter; before, the first one or two
  letters of a page were ignored. Enter right after typing no longer adds another player. In "To" of
  a message, the same letters typed again after the field was emptied find the same again. A late
  answer of the server no longer replaces what was found for the letters typed since, and Tab or
  Escape right after a letter closes the list for good.
- A date stays on one line in the list of teams on tablets ("28 Dec 2026"), and so does the last
  match in a team's record against each opponent.
- In windows up to about 830 px wide the headline of a match has the whole line; Edit and Delete
  stand below it.
- In Daylight, the bar at the bottom of phones and tablets no longer covers what is reached by
  keyboard, and the list of players has more room between Activity and the column beside it.
- On phones the record against each opponent shows the rating change without scrolling in every
  theme. It was cut off in all themes but Daylight, and for teams with a longer record there too.
  The narrowest phones (320 px) and a record with three digits can still need to scroll.
- On tablets the matches of a player no longer scroll sideways for a long callsign under "Entered",
  and the callsign no longer reaches out of its column.
- The theme select in the footer has the same arrow as every other select. On an iPhone it was
  nearly black in Dark. The calendar symbol of a date is light in Dark, too.
- The example in the empty name of a team ("think of a good name") is easier to read in nine themes.
- A field that suggests names stays red while in use, if it has an error.
- The lines under the header and above the footer show in nine themes where they were faint, or in
  Eggshell not to be seen at all. Daylight, 6x7 and 42 stay as they were.
- Seasons: "Season in numbers" shows each word above its number, as the record on the home, team and
  player pages does. "Previous season" starts at the edge of the page, and in the Daylight theme it is
  blue as every link.
- Server list: a long address breaks before one of its dots and a long owner at the seams of a
  callsign, only where the list is tight; the port stays with the end of the address. Before, one
  long value pushed the last update, and for admins the buttons, out of view for every row.
- Server list: on tablets a server keeps the row of phones, with owner, address, last update and
  the buttons under the name; the columns show from a window of about 1010 px. Before, the list
  scrolled sideways from 640 px and the name of a server stood in groups of letters. The page that
  asks before deleting a server shows the same row.
- Team page: in the record against each opponent a name breaks in its cell. On phones the table
  fits without scrolling sideways, and a team name in one word no longer makes it wider.
- An ordinary callsign no longer breaks inside a word in three more places: a match's players, the
  list of team invitations, and who entered a match. Where it does not fit its line, it breaks after
  a "." or "_" or before a capital, as in the player list. No sign is added.
- Long names: seven more places hold a team name in one word (up to 50 letters) or a long callsign.
  On phones the match page (the heading over the other matches of its teams, the note about a late
  entry) and "Online now" made the whole page scroll sideways; the team name over a match's players
  ran out of its box at every width; the caption of a team's matches, the link under "Your team" and
  the callsign of who entered a match made their table or card wider. The name breaks there now;
  ordinary names look as before.
- Player list: one long team name no longer takes the room of the callsigns. A team name in one
  word, which may have 50 letters, made every callsign on its page stand letter under letter on
  screens from 962 to about 1100 px wide, and pushed the list out of its box on phones. Such a name
  breaks now. Beside seven columns a callsign keeps room for nine letters; before, half of the
  callsigns were cut in the middle of a word at 962 px, also without a long name.
- The command that takes over the data of a bz-owl database is called `app:import:bz-owl` (before:
  `app:migrate_v2`).
- A deleted player who logs in again gets their account back, without a team; before, an admin had
  to restore it. To keep a player out, an admin disables the login. The page that deletes a player
  says so.
- A player whose name in the forum still belonged to an older account on the website could not log
  in. The name now goes to the player the forum gives it to, and the older account gets its number
  added ("Name_12").
- On phones and tablets "Your team" on the home page is short: rating, rank, record, and the
  last match, with a link to the rating history and all matches on the team's page. "Latest
  results" follows within reach and no longer jumps away while the page loads. Wide screens
  show everything, as before.
- Pages jump less while they load: the browser fetches the font of the Daylight theme
  together with the stylesheet, not after it. On phones the date of a match has a line of
  its own, so the page stays put when the date changes to the viewer's time zone.
- Every text can hold an emoji: messages, news, team descriptions, comments, reasons for a
  ban, and server names. Before, saving one ended in an error 500 on MySQL. Team names still
  refuse emoji. Run the database migrations with this update, and check that `DATABASE_URL`
  says `charset=utf8mb4`; with `charset=utf8` the error stays.
- The team list and the team page load faster, most of all in a league with many matches:
  the current ratings are read in one pass, and the number of database queries no longer
  grows with the number of teams or members. The home page and the seasons use the same
  ratings.
- The bundled Nginx sends pages, styles, and scripts compressed, and browsers keep the
  files under `/assets/` for a year. A server of your own needs the same settings
  (`docker/nginx/nginx.conf`).
- A red action (Delete, Deactivate) that wraps onto a line of its own on a phone starts at
  the left edge instead of standing indented; on one line it keeps its extra distance.
- In the Daylight theme form fields are 48 px high on phones with 10 px corners, as on the
  reference.
- A new team's name field starts empty; "think of a good name" is only its placeholder, so
  nobody founds a team of that name by accident.
- Time zones are written as the time zone field lists them, "America / New York", on the
  player page and in the footer too.
- The unread count at the envelope stays in place while you move from page to page; before,
  it vanished and came back on each one. Reading or deleting a message changes it at once. A
  new message shows within 5 minutes, or when you open your messages.
- In the Daylight theme a line divides the player card's name and buttons from the facts
  again, as on the reference.
- On phones the match form puts Score under the team, so a long team name gets the whole
  width, as on the reference.
- On wide screens a team's description and its preview stand side by side on the Edit page.
- The rating column of a team's recent matches is headed "Rating", as on the reference.
- A team's pending invitations show each invited player's picture or initial.
- The page that asks before inviting says on which weekday the invitation expires, "on Sun
  4 Oct".
- In the Daylight theme a player's and a team's activity stands in the same digits as ratings.
- Chrome no longer starts a line with the comma or full stop that follows a date
  ("Not counted: 12 Apr, fun match.").
- On a team's page your own row in the roster has the orange bar, and "You" stands right after
  your callsign; on phones it no longer drops below the country.
- The page that asks before inviting a player keeps to the narrow column of the other pages
  that ask first.
- In the Daylight theme "What happens" is as large as a card's title, and the trail above a
  page and "Cancel" are blue like every other link.
- A team's and a player's recent matches say "not rated" in lower case, as a value; the
  tag in the match list stays "Not rated".
- The head of a match page gives its length as "30 min", no longer "30 minutes".
- A team's pending invitations say when they were sent and when they expire as "5 days
  ago" and "in 2 days", in place of two dates with clock times.
- Page links on phones show the first, the current and the last page, so the oldest
  page is one tap away; Previous and Next are arrows there. The line beside them names
  the list and says "to" in words, "Matches 201 to 250 of 517": screen readers read
  "201–250" as one number.
- Inviting, accepting, declining, or revoking twice (a double click, or a message the
  worker handles again) no longer lands in the failed queue: when the first one already
  went through, the second ends quietly with a log line and tells nobody a second time.
  Two accepts of one invitation handled at the same moment now count once.
- Any player can be invited, also one on another team: accepting needs the player to be
  on no team, and declining always works. Admins no longer get to accept or decline
  someone else's invitation. The player page offers "Invite to Team" for any active
  player who is not on the captain's team.
- The invited player answers on the inviting team's page: a notice under its head says who
  invited them and until when, with Accept and Decline. A player on a team sees Decline and
  the way off their own team instead of Accept (leave it, or as captain hand the captaincy
  over, delete, or deactivate it). Accept and Decline ask first on their own page and take
  effect at once, so the team page shows the result. An ended invitation says why there
  (expired, withdrawn, or declined) for 30 days; after Accept it says "You accepted this
  invitation." in green, also for 30 days.
- The invitation list has no buttons any more: it says to open the team, and each team
  links to its invitation. Phones see who invited and the expiry under the team name. The
  list no longer shows what a captain sent; the team page does.
- A new invitation sends the player a private message from the inviter that links to the
  invitation; the e-mail placeholder links there too. A decline sends the inviter a private
  message from the player (and the captain one, when someone else invited); the decline
  page says so.
- Several Messenger workers can now run side by side. Inviting, accepting, declining, and
  revoking each decide under the team's lock, on what they read again there, so none
  overwrites another's answer: a decline or revoke after an accept is refused instead of
  marking the invitation declined or revoked; an accept after a revoke, or after the player
  joined another team, is refused instead of moving them; an invite to a team deactivated
  meanwhile makes no invitation. Two accepts of a deactivated team's invitation now send
  the player one message, not two, and the log names the invitation. Accepting or
  declining an invitation that is gone, and declining one that expired or was revoked, end
  quietly instead of landing in the failed queue.
- Joining a team on the website checks again under the same locks as accepting, so a join
  and an accept at the same moment can no longer move the player from one team to the
  other; both lock the team and then the player, so they cannot wait for each other in a
  circle. Joining through an open invitation marks it accepted. The operations docs say one worker is enough and several may run; with cron,
  wrap the worker in `flock`.
- A new match, message, reply, or news entry sent twice (a double click before the page
  has loaded, a second click before the next page shows, or sending again after an
  answer got lost) is stored once: the second one leads to where the first went, and
  the match is rated once. Each new form carries a one-time key for this. The same
  form changed after sending (for example restored with Back) is a new entry. A form
  opened before the change is refused once and goes through when sent again.
- A form refused as a whole says why, at its top: "1 problem needs your attention",
  then "Nothing was saved: this form had expired. Everything you entered is still
  here, so send the form again." It covers a refused one-time key and a refused check
  that the form comes from this website, on every form. Before, the match and message
  forms came back without a word, the news form said "This value should not be blank.",
  and the other forms showed "The CSRF token is invalid. Please try to resubmit the
  form." in a bare list. The summary has the focus, so a screen reader reads it at once;
  when a field has an error too, only the field errors show, and the field keeps the
  focus. The summary is red-tinted in Daylight and Dark and framed in the error red in
  the other themes.
- A pressed button stays locked until the answer is on screen: the next page, the form
  with its errors, or an error page. Turbo freed it as soon as the answer began to
  arrive, so a second press while the page was still loading sent the form again (a
  message could reach every recipient twice), and the second answer replaced the first.
  Without a connection the button is free at once; an answer that never shows a page
  frees it after 30 seconds, counted from the press. The lock keeps the button
  focusable (`aria-disabled`) instead of disabling it.
- Form errors reach screen reader users: a field with an error is marked invalid and
  tied to its error, then its help text, so both are read with the field; the error
  stands right below the field, framed in red (in Dark in the lighter error red, which
  reaches 3:1). Fields made of several controls (the match type, the duration, the
  teams of a match) are one named group. After a refused save the cursor is in the
  first field with an error. The player picker passes all of this on to its own input.
- The match form says "A match must have exactly 2 teams." at the teams again; before,
  this error was shown nowhere.
- A team cannot be named "no team", "none", or "teamless" when it is created or renamed,
  whatever the case, spaces, or punctuation ("No Team", "(no-team)"): the player list
  shows "no team" for players without a team, and the form says so. Operators can change
  the list with the `team.reserved_names` parameter (`TeamNameType`).
- Team names may have up to 50 characters (before 30; a migration widens the column).
  A longer, empty, or taken name gets a message on the form instead of an error page;
  several spaces in a row count as one, so "Night  Shift" is the name "Night Shift".
  Emoji, pictures such as ★, and invisible characters are refused; letters of any
  language, digits, spaces, punctuation, and symbols such as `+ | ~ $ €` remain.
- A message or reply without a subject or text gets "Enter a subject." or "Write your
  message." at the field instead of an error page; a subject or text of only spaces
  counts as empty (`MessageEditType`).
- Players no longer change their own username on the profile form; admins still can, so
  they can fix an inappropriate name (`PermissionEnum::USER_RENAME`, which no group holds).
  Referees lose the field too. The next forum login sets the name back to the forum's,
  unless an admin disables the login.
- A visitor who has not chosen a theme gets Daylight; before, it was snow. A chosen theme
  stays as it is (`ThemeEnum::getDefault()`).
- The match list shows who won: one table with a row group per match and one row per team
  by place, for any number of teams. Winners are marked, and draws and unrated matches are
  labelled. The numbers stand together at the right edge, each under its own header: Score,
  Rating after, and Change (rating and change are hidden on phones). The pointer tints the
  team row it is on. It no longer turns into cards on phones.
- A new match starts with empty scores, and a forgotten one is asked for: "Enter the score."
  Before, each started at 0, so a match saved without its scores counted as a draw; emptying
  a score led to an error page.
- A team plays a match at most once: the match form refuses a team chosen twice and
  says so at the repeat ("Choose a team other than team 1."), on create and on edit.
  Before, saving the new-match form as it opens stored the first team against itself
  and rated it (`MatchEditType`).
- Daylight: a falling rating is plum instead of red; red stays for delete and errors. The
  arrow before a rating change is an icon in the colour of the change.
- Themes colour a rating gain and fall through two tokens, `--rating-up-color` and
  `--rating-down-color`; only Daylight sets them so far. Without them the match list shows
  the change in the text colour.
- Match page: the line under a rating ("+25 · from 1200") fits its cell. It was wider than
  the cell in every theme and ran over the score in Daylight. Only the change is emphasised
  now, not "from 1200"; score and rating stand closer together, and the other columns keep
  their place.
- Match page: the players are readable on tablets. The results table left no room for its
  Players column on screens from 640 to 1023 px wide, so the header was cut and the names
  ran under the card's edge. There the table now has five columns, and the players stand on
  a line under their team's name. Long team names and callsigns wrap inside their cell, and
  the place column has room for two digits.
- One date format everywhere, day first ("Sat, 26 Sep 2026, 19:30 UTC"), replacing
  a mix of "2026-09-26 19:30", "Sep 26, 2026", and 12-hour times without a zone.
- The match form's date and time field is pinned to UTC and says so, so the stored
  moment no longer depends on the server's default time zone.
- The `GU-LEAGUE.REFEREES` and `VERIFIED` permission groups are top-level groups
  again (they were nested inside `GU-LEAGUE.ADMINS` in `config/services.yaml`).
  Referees record and edit matches; deleting a match is left to admins.
- Reimplemented the entire application on **PHP 8.4** and **Symfony 7.4**,
  with `declare(strict_types=1);` enforced in every file.
- Theme accent colors lifted to WCAG AA (found by the new axe-core contrast
  spec): the shared default primary moved from `#0284c7` (4.09:1 with white
  text) to `#0369a1` (6.25:1) for primary buttons and active navigation, and
  the skyblue login/logout and message-folder links on the sky-blue band got
  dark band inks (`#0c4a6e`) — previously 3.4:1 and 2.35:1.
- Match page AA fixes (found by the new match-detail contrast surface): the
  match head and the "last edited" note use the band ink
  (`--color-on-background`) instead of surface gray (unreadable on dark bands
  like 6x7, sub-AA on the skyblue band), and accent text on the tinted winner
  chip and winner row gets `--match-chip-ink` overrides in the themes whose
  vivid primaries fall below AA on their own tint — simple-orange (2.04:1),
  6x7 (2.52:1), fabulous (3.76:1), cream (4.18:1).
- 6x7 buttons follow the theme's light-component language: light sky-blue
  fills with dark ink and a deeper border (mirroring the active nav pill)
  replace the inherited dark-blue primary, which sat at only 2.03:1 against
  the dark band — below the 3:1 component-boundary rule — and the
  transparent secondary, which was invisible on the band. The shared
  success-button default is one green step deeper (`#15803d`) so white
  labels reach AA (5.0:1 instead of 3.3:1).
- Message folder tabs (Inbox/Sent) use the band ink (`--color-on-background`)
  instead of surface text color — on 6x7's dark band the inactive tabs were
  dark gray on a dark background image and effectively invisible, a class of
  bug axe cannot catch (it cannot compute contrast against image/gradient
  bands). Themes whose vivid primary cannot carry text on their band got
  explicit `--folder-link-active-color` / `--folder-link-hover-color` inks
  (simple-orange, fabulous, 42 — the latter marks the active tab by weight
  and its orange underline like its nav). Skyblue's band-only link inks no
  longer leak into every theme: they lived on the `:root` defaults, which
  cascade into all themes and had overridden each theme's own accents.
- Replaced the custom add-on framework with standard Symfony controllers,
  services, and form types.
- Replaced **Smarty 3** templates with **Twig 3** (`templates/`).
- Replaced raw **PDO** plus the custom DB class with **Doctrine ORM 3** and
  attribute-mapped entities. All tables use the `bzowl_` prefix.
- Replaced the custom `loginSystem` add-on with BZBB-delegated session
  authentication (`src/Integration/BZFlag/Bzbb/`). No more local password
  storage.
- Ported the ELO rating algorithm from the legacy system into
  `src/Service/EloCalculator.php`, consumed by `src/Service/MatchService.php`.
- ELO rounding: rating changes round to the nearest integer (0.5 rounds away
  from zero) and any non-zero expectation gap moves the rating by at least
  one point (the legacy `floor()` rule could round an expected win down to 0;
  the interim truncation rule shrunk every exchange toward zero); the
  duration factor is applied before rounding. Nearest-integer rounding keeps
  every applied change within half a point of the mathematically ideal value,
  so the integer rating chain no longer drifts away from the ideal trajectory
  (~40 % of updates shift by one point; rankings are unaffected). Run
  `app:rating:replay` to apply the new rule to already recorded matches.
- The ELO rating shown on team pages and the team list ordering are derived
  from the match history (`bzowl_match_result.new_rating`).
- Centralised permission management on `PermissionEnum`, replacing the
  legacy string-based permission flags.
- `make theme-shots` page captures are full-page now — the tool had only shot
  the 1280×900 viewport crop while the docs claimed full-page, hiding
  everything below the fold. Persona login verification waits for the
  greeting to be attached instead of visible, because the mobile tier keeps
  the nav hidden behind the burger toggle.

- Upgraded the framework to **Symfony 8.1** (`8.1.*`), together with
  `doctrine/doctrine-migrations-bundle` 4.0, which that upgrade requires. The security
  voters now take the extra `Vote` argument Symfony 8 passes to `voteOnAttribute()`, the
  unused `UserEntity::eraseCredentials()` is gone (`UserInterface` no longer declares it),
  and one keyboard-focus E2E spec drops the web debug toolbar, whose panels now open on
  focus. Voters also explain their deny decisions through `Vote::addReason()`, so the
  profiler and `Access Denied.` messages now say why a check failed.
- The dark theme's diagonal background lines come from an SVG tile now
  (`assets/images/bg-dark-tile.svg`) instead of the PNG. On high-resolution
  screens and zoomed pages, the browser smoothed the PNG into a faint blur; the
  SVG keeps every line pixel sharp, and on screens with one screen pixel per CSS
  pixel it matches the PNG pixel for pixel.
- The vertical body fade of the "42" and "6x7" themes is an SVG gradient now
  (`assets/images/bg-dark.svg`) instead of the PNG. The redraw reproduces the
  original ramp (#2E2E2E at the top, black in the middle, and back) including
  its slightly transparent edge columns; a pixel diff of the theme shots against
  the PNG version stays within 3/255 per channel, so the pages look unchanged.
- The navigation has no "Home" entry anymore: the logo (the owl and "BZOWL") leads
  home. Every theme shows it at the start of the header now; before, only daylight
  did, so the other themes needed the entry.
  On the home page the logo is marked as the current page for screen readers.
- The menu labels, the menu's accessible name, and the greeting are translated
  now.
- On phones, table headings such as "Active teams" are readable in the dark
  themes (42 and 6x7): they stand on the page background there, so they take the
  page's heading color. In theme 42 the menu button on phones is white instead
  of gray on the dark background.

### Removed
- SVN, `register_globals` / `magic_quotes_gpc` assumptions, Smarty, and the
  add-on loader. See `Documentation/INSTALL` and `Documentation/DEVINFO` for
  the legacy installation/development model — they no longer apply.
- The `bzowl_team.score` column (never-updated legacy denormalization; team
  ratings are derived from match history).

### Security
- A page taken over from the old website is cleaned before it is shown: a form, a script, or a
  click handler in its text no longer reaches visitors. The home page did this already.
- In production, the content security policy no longer blocks the website's own scripts in
  Chrome and Firefox. Before, none of them ran there; the development setup did not show it.
- After a logout, or when the login has ended, Back no longer shows the player's last pages
  from the browser's memory, nor the unread count.
- Links in private messages (late match reports, invitations) are built from `DEFAULT_URI`,
  never from the request's `Host` header, which a client can forge. The install guide
  now sets `SYMFONY_TRUSTED_HOSTS`, so production refuses any other host.
- The buttons that accept, decline, and revoke a team invitation, and "Invite to Team",
  now check that the post comes from this site, like every other form. Before, the
  token they sent was never checked; only the browser's rule for the session cookie
  (SameSite=Lax) kept most other websites out. A refused post answers 403 instead of
  leading to the login.
- Sessions are established only via BZBB; no tokens, no JWT, no API surface.
- Admins explicitly cannot read other users' private messages
  (`src/Security/MessageVoter.php`).
- All responses are constrained by CSP headers; inline `style=` and inline
  `<script>` are disallowed.

---

## Legacy (bz-owl 1.x, ≤ 2014)

Release notes from the original **bz-owl** project. Preserved verbatim for
historical context — these refer to the legacy PHP 5.3 / Smarty / SVN codebase
under `web/`. Names such as `loginSystem`, `pageSystem`, `pathLoaderSystem`,
and `teamSystem` refer to legacy add-ons, not the 2.x architecture.

### 1.4 (2014-04-02)
- `/web/index.php` now calls a new add-on called `pathLoaderSystem`
- `pathLoaderSystem` add-on uses modules that can flag a user as banned
- improved `loginSystem` logic and its local login module now logs invalid
  attempts (5 invalid attempts within 1 day disable login ability for 1 day,
  beginning with oldest invalid attempt during the day)
- local login module of `loginSystem` can now set special permissions
- logout now works with new `logoutSystem` add-on
- match rss now built by `matchServicesRSSSystem`
- renamed `players*` classes to `users*`
- updated smarty engine
- team page is now handled by new `teamSystem` add-on
- classes have been enhanced to follow the MVC scheme

### 1.3.2 (2011-07-25)
- `loginSystem` add-on sets user join date properly now

### 1.3.1 (2011-07-23)
- fixed account activation query
- `pageSystem` add-on can now add new pages

### 1.3 (2011-07-22)
- Replaced login add-on with an entirely new `loginSystem` that provides a
  better framework
- fixed a bug that did not reset a user's teamid upon deletion of a team
- New `pageSystem` add-on to control which page is shown without directly
  editing db

### 1.2.1 (2011-06-23)
- Minor theme changes
- show unfinished themes by config option
- updated db structure to avoid periods in table names
- Partial reimplementation of Teams page by a new `teamSystem` add-on

### 1.2 (2011-05-13)
- overall code re-organisation, concentrating on readability
- several database structure changes to fit new add-on system
- rename player to user at new code
- new login add-on (in progress)
- new maintenance add-on (partially done)
- fix some markup problems
- serve xhtml using MIME type `application/xhtml+xml` on production environment
- implement database update script
- db class error reporting with fallback to text file
- add example `teamStats` add-on
- downgrade `web/CMS/announcements` to keep compatibility with ducati code
- implement new pm system as add-on
- implement new static page editor as add-on
- implement new news system as add-on
- drop Login, News, Rules, FAQ, Links, Contact and Bans folders
- add 6x7 prototype theme (partially done)
- add example `.htaccess` file to use with new add-on loader
- implement add-on loader script, using new lookup table in db
- switch to smarty template engine
- rename `web/styles` to `web/themes`

### 1.1 (2011-02-25)
- display of private messages using new code, otherwise use old code
- drop `web/CMS/navi.inc` and replace it by the new `Layout.php` and the
  templates
- add `php.template` in styles dir and per theme for old world pages
- new code does no longer use `web/CMS/siteinfo.hp`
- add `web/CMS/classes` to be used by new `web/CMS/site.php`
- new site config settings using `settings.php`
- new code uses integrated template library
- new code uses PDO

### 1.0 (2010-10-06)
- initial stable release
