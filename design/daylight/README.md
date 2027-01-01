# Daylight

> Plain text in daylight: navigation within thumb's reach.

The specimen `index.html`, the example pages `pages/` and the renders `shots/` are
generated (see [`../README.md`](../README.md)). Review of the renders: [`REVIEW.md`](REVIEW.md)

## Idea

The friendliest and most accessible of the proposals. It is built on **Atkinson
Hyperlegible Next**, which the Braille Institute designed for people with low vision
(unambiguous I/l/1, 0/O). Colour comes as a **complementary pair with fixed meanings**:
ultramarine orients (header, navigation, links, info), tangerine acts (primary buttons,
login, winner, "New"). On phones the navigation is a **tab bar at the bottom**.

## Rules

The binding rules (colours and their meaning, actions, icons, typography, dates, mobile,
rank images) are in [`docs/design/daylight.md`](../../docs/design/daylight.md). This
README records how they came about.

## Risks

- The radius and the white surfaces are close to the generic app look; the rules "cards
  only for things" and "tints only for status" have to be kept.
- Green/red for rating changes is used here in addition to the arrow and the sign (never
  alone), on purpose unlike the other proposals.
- The tab bar takes 61 px of height; on very small devices it has to be checked whether
  it should hide while scrolling.

## Implemented as the theme `daylight`

Implemented in `assets/styles/themes/_daylight.scss`, with optional layout hooks (logo,
header actions, nav icons, primary entries; described in
`docs/patterns/add-scss-theme.md`). The result as a sentence, the
forms, "Online now", the pages of the player list and the rank images are in the app; one
row of links took the place of the footer groups ("The league's own texts").

The rank images replace the earlier letter badges (A–D, N). They are the league's own
images, redrawn as SVG (`assets/images/ranks/*.svg`, from the proposal
`design/proposals/daylight-data-2`), and they stand next to the number. The PNG
originals stay next to them.

## Decisions from the review (2026-09-27)

On the [review](REVIEW.md):

| Point | Decision |
|---|---|
| Duplicate news, meta sentence in the hero, "8 players" vs. 6 chips, "Create a team" for logged-out visitors, "· 30 min" line break | Fixed (mockup). |
| Hero text | Fixed: "Welcome to …" plus one sentence about the league. In the app it comes from translations (`home.intro.*`). A text the league wrote, such as the one of its old website, takes the place of the sentence (`home-own-text`; the user, 2026-12-24). |
| Decorative circles | Stay for now (the brand colours as "the owl's eyes"), purely decorative and never behind text. |
| Active state | Tangerine everywhere. The rule, stated precisely: **ultramarine orients, tangerine means "you / here / act".** |
| Negative score (−7) | Team scores are never negative in BZFlag (player scores can be). Mockup data corrected; in the app the form now validates `>= 0`, and the fixtures no longer create negative scores. |
| Referee as a player | Intended: a referee may play in the same match. |
| Can referees delete matches? | No. Referees create and edit; admins delete (`MATCH_DELETE`). Mockup: `match-referee` only with Edit, `match-admin` with Edit + Delete. |
| Avatar tints | Neutral (sky tint, blue initial). Later: the player's uploaded avatar picture, if there is one. |
| Pagination of the player list | Added in the mockup; the real `/users` list has it too by now (`templates/components/pagination.html.twig`). |
| News page too empty | The list uses the full width; reading text stays limited to 65 characters. |
| "Match #20" in the breadcrumb | Stays: the ID is the stable reference the league uses. |
| Date "09/26/2026" in the input field | Not a bug: the browser formats `datetime-local` in its own language. |
| Tab bar over "13.13" (focus shot) | Not a bug: it is a section of the screen; content runs under the bar, and the end of the page stays reachable. |

## Decisions on actions (2026-09-27)

Checked on five variants of the match page, from a referee's point of view.

| Point | Decision |
|---|---|
| Contradiction "tangerine for actions" vs. "primary button" | Made precise: tangerine is the **one main action** of a view. |
| Edit | On detail pages the main action: **tangerine, without a pencil icon**. Red rejected: red means delete. |
| Icons | Sparing. Removed from Reply, New message and Add a team; the bin (delete) and Log in keep theirs. |
| Back to the overview | Breadcrumbs across the whole system; "← Back to …" buttons are dropped. |
| Delete | Stays **filled red** with a bin, also as the entry point on detail pages. A quieter variant with a red outline was rejected. |
| In the app | Breadcrumbs and actions in the page head on the match, team, player, news and message pages (`templates/components/breadcrumb.html.twig`, `delete_button.html.twig`). |

## Follow-up check: shots, review and app (2026-09-27)

Shots rendered again. Fixed in the mockup:

| Point | Change |
|---|---|
| Timeline | The reference time is Sun 27 Sep 2026, evening (`_tools/data.py`). The message "Match on Saturday?" is now from Friday, and the news "Season 12" from 27 Sep instead of from the future. |
| Date format | Day first everywhere ("26 Sep", "Sat, 26 Sep 2026, 20:35 UTC"), see the rules. |
| Counters | "On this website" and "On game servers" are neutral (`.count--neutral`); tangerine only for unread items. |
| Specimen | Ultramarine without "active navigation", mono without "clock times"; the icon and action rules made precise. |
| Delete in a message | Spaced apart from the reply buttons. |
| Layout | The match headline no longer breaks at the hyphen ("Leffler-/Stark"). On phones the pagination shows Previous · current page · Next on one line. Activity in mono on phones. |

Followed up in the app (`assets/styles/themes/_daylight.scss`):

- Base text 17 px (18 px from `md`) at a line height of 1.6, small print at least 14 px;
  the header navigation stays at a fixed 16 px so it fits on one line from `lg`.
- Tables without stripes.
- Reading text (`.user-content`) limited to 65 characters; news lists have bullets again.
- "Winner" as a tangerine badge, rating deltas with arrow, sign and colour.
- "Online now": counters neutral, hidden at 0.

Settled since: the header band is one row from 1024 px, for admins too; the menu has no
"Home", the logo leads there; the button says "Login" here and in the app.

## Player picker and message form (2026-09-30)

| Point | Decision |
|---|---|
| One widget for players | The recipients of a message and the participants of a match are chosen with the same picker (chips + search). Technology: symfony/ux-autocomplete (Tom Select); the mockup uses its class names. |
| Players and teams | One "To" field for both (revised 2026-09-30; at first two fields, as in legacy). With one field, "required" is an ordinary rule on the field instead of "both optional, but one must be filled". Suggestions in two groups, "Players" before "Teams". The match form uses the same widget for players only. |
| Search | From the first character; exact match, then prefix, then "contains". |
| List in the flow | The suggestions push the form down instead of covering it, so on phones nothing ends up under the tab bar. |
| Match | Checkbox lists replaced; "Members of {Team}" first, other players by search. |
| New message, reply | New pages `message-compose` and `message-reply`. The reply shows the original collapsed ("Replying to …") above the form. |
| Preview | No preview step as in legacy: the sent message is visible right away. |
| Mockup data | `tankgirl` now belongs to Treutel-Olson in the player list too (matching `TEAM_MEMBERS`). |

## Required fields (2026-09-30)

| Point | Decision |
|---|---|
| Marking | Daylight keeps its convention: required is the normal case and stays unmarked (`required` or `aria-required` in the markup); optional fields say "optional" after the label. No asterisks. Added as a rule to `docs/design/daylight.md`. |
| Mockup followed up | "Team color" in the match form is optional (as in the app) and now labelled so; every required field in the match and message forms carries `required`. The specimen shows an optional field. |
| Proposals | Each proposal marks required fields in its own language, always with the word "required": Overprint with a purple control circle ("a checkpoint on your route"), Playbill in the red second colour, Stickerbook with a Sunshine label (described only; the form mockup is still to come). |

## Rating without an official match (2026-10-04)

| Point | Decision |
|---|---|
| Display | No separate "not rated" state: a team without an official match shows the starting rating 1200 with the rank image 1200, like any other rating. |
| Why | The code should stay as simple as possible: one path in the template (`templates/components/rating.html.twig` takes only `score`), no extra flag in the view model, less testing effort. |
| Rejected | An empty dashed circle with "not rated yet" for screen readers, and the number in parentheses, "(1200)". Both were implemented briefly and removed again. |
| Followed up | `docs/design/daylight.md` (section "Rank images"), the mockup `design/daylight` (team list, legend, specimen) and the proposal `design/proposals/daylight-data-2`. |

## Match list (2026-10-08, revised 2026-10-09 and 2026-10-10)

Worked out in nine rounds with separate UX and UI reviews, and from round 7 a player's view:
[`design/proposals/match-list`](../proposals/match-list/README.md).

| Point | Decision |
|---|---|
| New page | `matches` (match list): page head with `<h1>` and an introduction, then every match newest first, 9 per page in the mockup. The "Matches" navigation entry, the breadcrumbs and "All matches" now lead here instead of to the match page. |
| One table | A semantic `<table>` with a hidden caption and a visible header row: # (place), Team, Score, Rating after, Change. Each match is a `<tbody>` headed by a date row, `<th scope="rowgroup">` spanning every column, with the labels (Fun match, Draw, Not rated) and the note "Only one result recorded". No row spans, no ARIA roles, no `headers=`. |
| One layout for 2 … n teams | One row per team by place, the same numbers as the match page's "#" column: a draw shows 1, 1; a shared win marks every first place. The one-line "A 5 : 3 B" row has no form for three or more teams. |
| Never restacked | The table keeps its display at every width. On narrow screens the rating and the change leave: their cells are hidden and their `<col>`s are zero wide, because the date rows still span five columns. Both are the last columns; a hidden cell further left would let the next cell slide into its column. |
| Numbers at the right edge | Since 2026-10-10 (rounds 7 to 9): Score, Rating after, and Change stand together at the right edge, each in its own column (4.25, 7.5, and 5 rem); the team column takes the rest. Every value has its own header, and the list reads like the season standings. The price: a short name stands up to about 770 px from its score at 1280 px; the row tint bridges it. Before that (round 6) the score sat beside the names in a team column that grew in rem steps; those steps are gone. |
| Edges | The date shares the names' edge; places hang left in their own column; labels and the note wrap flush under the date. |
| Marking | The winner's name is bold and its score sits on a tangerine tile with the darker edge; losing scores get no tile. A draw marks nothing and says "Draw" as a label. Screen readers hear ", winner" after the team link. |
| Rating after | Rank image and the number in the regular weight: a bold rating beside the winner's bold name and score was too loud. Matches that are not rated leave the cell blank; the date row says why. |
| Change | The news of a match (the rating was known before), so it has the rating's size: bold, in the gain or fall colour, with its arrow right before the sign. A zero change is muted and mutes the rating. A diagonal arrow was tried and rejected: it reads as "opens elsewhere" among links. |
| Targets and states | 44 px targets drawn by a pseudo-element on the links, so the focus ring hugs the text. A pointer tints the team row it is on in sky (`--c-sky`, the app's table hover); keyboard focus tints the whole match (`:focus-within`). The mockup's `.data-table` rows still use `#f7f8fd`. |
| Data | `MATCH_LIST` in `_tools/data.py`: two, three and four teams, a draw, a fun match, a win entered second (#15), and an old match with a single result (#13). Rated two-team matches carry the ratings before and after. The four-team match is invented: the app's form allows two teams today. |
| Superseded | The first version (2026-10-08): a Date column with a list of standing lines per match (`.match-list`, `.standing-lines`, `.standing-line*`), the date above its teams on phones. |
| In the app | Done 2026-10-09, the numbers at the right edge 2026-10-10: `templates/pages/match/list.html.twig`, styles in `pages/match.scss`, `components/_rating-cell.scss`, and `themes/_daylight.scss`. The home and match page widgets keep the one-line result rows for now. |

## Rating falls: plum (2026-10-09)

| Point | Decision |
|---|---|
| Colour | A falling rating is plum, `--c-fall` `#8e2c74`: arrow ↓, sign −, and colour together, never colour alone. A gain stays green (`--c-success`) with ↑ and +. |
| Why | Red means delete or error only. A fall is not an error. Plum also stays apart from the gain's green for people with red-green colour vision deficiency: simulated, the colour difference to the green is about 40 (deuteranopia) and 64 (protanopia) for plum, 19 and 18 for red, 29 and 15 for a rust red. |
| Rejected | Rust red, to make losses stand out: it sits closest to the winner's tangerine (losing rows in the winner's colour family), becomes the same olive as the green for protanopia, and is still red. A raspberry (`#b0245e`) separates worse than red for deuteranopia. Berry (`#9c2a6a`) would be the fallback if plum reads too quiet. |
| Contrast | 7.60:1 on white, 6.36:1 on the sky hover tint (specimen). |
| Followed up | `system.json` and `system.css` (`--c-fall`, `.delta--down`), so the match page, the match list and the specimen use it; the proposals `match-list` (round 6) and `daylight-data-2` (where it came from, rule change #2). In the app since 2026-10-09: `assets/styles/themes/_daylight.scss` and the palette in `docs/design/daylight.md`; since 2026-10-10 as the theme tokens `--rating-up-color` and `--rating-down-color`, which other themes may set too. |

## Match page: the players on tablets (2026-10-10)

A fix for the app's results table, with five options compared on the real page:
[`design/proposals/match-results-players`](../proposals/match-results-players/README.md).

| Point | Decision |
|---|---|
| Problem | The app's match page has one results table with six columns: #, Team, Score, Rating, Color, Players. Five have a fixed width. On screens from 640 to 1023 px the table is 606 or 702 px wide and nothing was left for the players: 41 px at 768 px, less than the cell's padding. The header read "P", and the names ran under the card's edge, out of reach because the card does not scroll. |
| Three layouts by table width | Below 37.5 rem: one card per team, as before. From 37.5 to 56 rem: five columns, and the players on a second line under the team name, running to the card's edge. From 56 rem: six columns, as before. The widths are the table's own (container queries), not the screen's. |
| Why a second line | Scores and ratings stay in columns, so any number of teams compare at a glance, and five callsigns fit on one line. It is the pattern of the summary card, which shows the winner's players under the winner's name. |
| Nobody recorded | No second line on tablets. The dash of the wide table needs its column header to mean something. |
| Long names | Team names and callsigns wrap inside their cell at every table width; a callsign can have 31 characters and no space. The # column has room for two digits. |
| Still a table | The markup is unchanged apart from classes. On tablets each row is a grid with the same tracks, and the "Players" header stays for screen readers. |
| Rejected | Cards up to 56 rem (four teams are 1500 px tall, and the scores no longer line up); six columns with less padding (37 px for the players at 640 px, callsigns split in the middle); players under the team name at every width (changes the desktop layout, which works). |
| This mockup | No page changes. The match page here is the target state (proposal 7 in [`../README.md`](../README.md)): a scoreboard with a line-up per team, so it has no Players column that could run out of room. Checked at 640, 768, and 1001 px: nothing is cut. When the app gets the scoreboard, the results table and this fix go. |
| In the app | Done 2026-10-10: `templates/pages/match/_match.html.twig` and `.match-results` in `assets/styles/pages/match.scss`; rule in `docs/design/daylight.md`, "Match page"; checked by `tests/e2e/match_show.spec.ts` at 640, 768, 1024, and 1280 px in Chromium and Firefox. |

## Home page: the shipped home, news in full (2026-10-19)

The mockup's home page now shows what the app ships, not the old hero and widgets.

| Point | Decision |
|---|---|
| Page | A short welcome with "Browse teams", the news, then "Your team" (persona `player`) beside "Latest results" (the match-list table, the viewer's rows marked). The hero, the announcement, the four widgets, and "How the league works" went. Online now and Top teams come later. |
| News rule | The newest entry always, in full with its formatting; the next ones only while they are at most 14 days old, three at most. In the demo data (27 Sep) the third entry is 15 days old, so it only counts in "All 4 news". |
| Why one current entry | A panel (two players, design, accessibility, league admin) agreed: players open the site to see whether their match is in, what their rating is, and what changed. One announcement they can read as written beats three cut-off teasers, and weeks-old posts must not push their team and the results down. |
| Review | Four independent reviewers (a regular player, a new player, visual design, accessibility) compared the old home shots with the data proposal. All agreed on the rule above, one column, and no Online now or Top teams for now. Applied from single reviewers: headings in an entry move below its title (`#` → `<h4>`); "Browse teams" in the welcome; a long newest post in the demo data (list, heading, link), so the phone shot shows the length; the news form asks for an image description. |
| In the app | `templates/pages/home/_news_strip.html.twig`, `src/Service/HomePageService.php` (`keepFresh()`, `shiftHeadings()`), `.news-entry` in `assets/styles/pages/home.scss` and `themes/_daylight.scss`; rule in `docs/design/daylight.md`, "Home page". |

## Last matches on phones (2026-10-23)

A fix for the rating ledger ("Last 3 matches played" in "Your team", and the same table in
the team page's rating card) at 320 px.

| Point | Decision |
|---|---|
| Problem | The "Change" and "Rating after" headers do not wrap, so they took 83 and 116 px. The match column was squeezed to a few letters ("agains t", "Dibbe rt"), and the table was 271 px wide in a 252 px box (home) and a 220 px box (team page), which cut off "Rating after". |
| Stacked rows below 24rem | Each match takes the full width; its change and rating sit on a line below, under their headers. The rows share the table's columns (subgrid), so the numbers line up at any header length or text size. From 24rem nothing changes: the 768 and 1280 px shots are pixel-identical to before. |
| Why 24rem, not 30rem | 30rem would mean one layout fewer, but it would also change boxes from 384 to 480 px wide, which already fit. |
| Rejected | Three columns with smaller, wrapping headers and less padding: still 5 px too wide on the team page at 320 px, and 89 px too wide with a long one-word team name. Scrolling the table sideways: worse on a phone. |
| Review | An independent frontend reviewer approved with changes: subgrid instead of fixed 4.5rem number columns, no doubled line under the header, "Not rated" checked at 200% text. Open: check with VoiceOver in Safari that it is still read as a table. |
| In the app | `@container (width < 24rem)` for `.ledger` in `assets/styles/pages/home.scss`; rule in `docs/design/daylight.md`, "Home page"; checked by `tests/e2e/home.spec.ts` at 320 px. |

## Team record: the pie (2026-10-24)

| Point | Decision |
|---|---|
| What | Won, drawn, and lost of a team's official two-team matches as a pie, in the team page's Statistics card and in "Your team". New example page `team` (head, About, Statistics); the specimen shows four sample records under "Record pie". |
| Shape | A plain pie, 5.5rem, above the numbers in a narrow box and beside them from 22rem. Rejected: a ring with the total in the middle (it repeats "Official matches", and a small share reads better as a wedge than as a short arc); "always beside" (the labels wrap at 320 px). |
| Share | Always shown, under each number. Rejected: the share only on highlight, with the labels as buttons and a live region: three tab stops per card and an announcement for a number the page can simply print. |
| Colours | Won leaf green, lost plum (the rating gain and fall), drawn the new draw slate `#8a8fa8`. Warm greys failed: for deuteranopia they look like the green. All 12 app themes have their own three colours, checked for 3:1 on the card and a CIEDE2000 distance of at least 20 between slices for normal vision and simulated protan, deutan, and tritan vision (`var/mockups/record-pie/palette.py`). |
| JavaScript | Only an extra: pointing at or tapping a slice or a number links them, and the pie draws in once (each slice grows from its start), never with reduced motion. |
| Review | Three independent reviewers (UI designer, Symfony engineer, frontend developer), three rounds; all approved. The user signed off on 2026-10-24. Gallery and shots: `var/mockups/record-pie/`. |
| In the app | Rule in `docs/design/daylight.md`, "Record pie". |

## Home page: the rating line, not the pie (2026-10-24)

| Point | Decision |
|---|---|
| What | "Your team" on the home page shows the rating line after the numbers; the pie stays on the team page. The user: the rating line matters much more there than the pie. |
| Why the line was missing here | The mockup's "Your team" never had the rating line (since 2026-10-19), while the app always showed it. Now the mockup draws it with the app's geometry (`RatingLineBuilder`, ported to `rating_line_geometry()` in `_tools/build.py`). |
| Numbers without the pie | Won, Drawn, Lost, and Official matches stay, without swatches and shares: both only make sense as the pie's legend. |
| Specimen | New section "Rating line" with four samples: small changes (span at least 100 points), only falls, one rated match, none. |
| Shots | Like the data proposal: also `mobile/<page>-320.png`, and `shots/axe.json` with axe-core results and horizontal overflow per page. |
| Order | A: numbers, then the line, as the rules already said. Rejected B (the line first): it separates the note on what counts from the numbers, and the sentence says "over 8 rated matches" before the reader sees what 8 counts. |
| Accessibility | The sentence is the line's text alternative, so the SVGs are `aria-hidden` (one was hidden by CSS anyway, the other repeated the sentence). With one rated match the note "one step per match" goes, since there is no line to read. |
| Review | Three independent reviewers (UI designer, Symfony engineer, frontend developer); all approved with changes, two chose A. The user approved A on 2026-10-24. Gallery and shots: `var/mockups/home-rating-line/`. |
| Label size | Done as the next step; see "Rating line: four sizes" below. |
| In the app | `pie: false` for `templates/components/team_record.html.twig` in `templates/pages/home/_your_team.html.twig`; `templates/pages/home/_rating_line.html.twig`. |

## Rating line: four sizes (2026-10-24)

The labels and the dates changed on 2026-10-26: see "Rating line: start on the left, the span in the note".

| Point | Decision |
|---|---|
| Problem | The line's SVG scaled with its box, so its 14-unit labels rendered at 9.7 px (team page, 320 px phone) to 18.1 px (home, 1024 px). |
| What | Four sizes, 240, 320, 480, and 640 units wide; the box shows the largest that fits and never enlarges it. Labels now stay at 12.9 to 14 px on the home and team page at every width. |
| Rejected | CSS only (cap the 320 line at 360 px, the 640 line from a 640 px box): phones kept 9.7 to 12.1 px. Three sizes: up to 239 px left empty. One SVG with labels outside it: needs inline positions, which the CSP forbids. |
| Details | Thresholds in px (300, 440, 600), since the labels are measured in px; only `>=` queries in ascending order, since ranges per size showed two lines at a fractional box just under a threshold (found by the frontend review). The dates under the line say "First rated match:" and "Last rated match:" to a screen reader. Dots only while a step is at least 10 units wide. A narrow no-break space keeps "↑ +31" together. Forced colours use system colours; print keeps the line on one page. |
| Review | Three independent reviewers (UI designer, Symfony engineer, frontend developer) chose four sizes; the user approved on 2026-10-24. After the change a frontend team (CSS and responsive, accessibility, browsers and markup) approved with changes, all applied; Chromium, Firefox, and WebKit agree. Gallery and shots: `var/mockups/rline-size/`. |
| In the app | `RatingLineBuilder::SIZES` and `buildSizes()`, `YourTeamViewData::$ratingLines`, `RatingLineViewData::dots()`, `components/_rating-line.scss`; checked by `tests/e2e/rating_line.spec.ts`. |

## Wide tables: keyboard and edge shadow (2026-10-25)

| Point | Decision |
|---|---|
| What | A table wider than its frame is a tab stop named by its caption while it is wide; the arrow keys scroll it. A shadow at a side shows more is hidden there. |
| Why | The HTML Standard leaves it to each browser whether Tab reaches a scroll box and gives it no name; Firefox and Chrome 130+ reach boxes without links, Safari none (WebKit bug 277290). |
| How | A small controller sets tabindex, role region, and aria-labelledby only while the table is wider by more than a pixel; never while the box has focus. The ring is the links' ring. The shadow strips stick to the frame's sides over the table, so frame and ring stay whole. |
| Rejected | Fixed tabindex in Twig (empty tab stops on desktop); doing nothing (Safari, no name); scroll shadows as backgrounds (the table's own backgrounds cover them); a mask (it cuts off the frame and the ring); a fade into the table colour (invisible at the start). |
| Review | Independent UI designer, Symfony engineer, and frontend accessibility reviewer approved; the user signed off on 2026-10-25. Shots: `var/mockups/table-focus/`. |
| This mockup | The specimen shows "Wide table": the opponents table in a narrow box, at rest with the shadow at the end and reached with Tab. The frame's padding moves to the table there, because a sticky strip stops at the padding (the app's frame has none). |
| In the app | Rule in `docs/design/daylight.md`, "Wide tables". |


## Smallest width: 20rem (2026-10-25)

| Point | Decision |
|---|---|
| What | Every page fits 20rem without scrolling sideways: 320 px at the default text size, more with larger text. Below it, no promise. |
| Why | Narrow widths come mostly from enlarging: a 360 px phone at 150 % zoom has 240 CSS px, a desktop at 400 % has 320 (WCAG 2.2, 1.4.10 Reflow). 20rem is the common 320 px and also covers a larger default font. |
| Rejected | A fixed `min-width` (zoomed phones would scroll sideways); rewriting the viewport by script (undoes the user's zoom); 320 px alone (misses a larger default font); a lower floor such as 240 px (the theme switcher and the Login button would need changes). |
| Review | Three independent frontend reviewers (accessibility, CSS architecture, devices and design systems); the user first chose 320 px and then left 320 px or 20rem to me on 2026-10-25. All pages met it already. |
| In the app | Rule in `docs/design/daylight.md`; checked on every page by `tests/e2e/min_width.spec.ts`. |

## Team page: the roster (2026-10-25)

Taken over from [`design/proposals/daylight-data-2`](../proposals/daylight-data-2/README.md),
one part at a time: every part is agreed with the user before it goes in.

| Point | Decision |
|---|---|
| What | The team page lists every member under "Roster (8)": the captain first with a "Captain" tag, the viewer's own row marked "You" with the tangerine bar, then country with flag, the rating with its rank image, and the last login ("48 min ago", or "never"). On phones the country and the last login move under the callsign. |
| As in the proposal | Markup, data, and look of the proposal's roster; two members show the picture they uploaded. Not taken over: the "Remove" buttons for captain and admins. |
| Data | The proposal's eight members, with its `player1` as this mockup's `player`. The team now has 8 members on its page too, as in the team list. |
| Viewer | `team` is seen by the member `player`, as in the proposal, so the header shows the inbox and the avatar. |
| Heading | Above the box, like About and Statistics on this page (the proposal puts it inside). |
| For the app | Since 2026-12-16 the own row wears the bar (`is-you`, as on the player list) and "You" stands after the callsign and its tags; before, it came at the end of the cell, on phones under the country line. The page is the same for everyone; `team_viewer_controller.js` marks the row once the actions frame says who is looking. Check: `team_show.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page: pending invitations (2026-10-25)

Taken over from [`design/proposals/daylight-data-2`](../proposals/daylight-data-2/README.md),
agreed with the user on its own.

| Point | Decision |
|---|---|
| What | Below Statistics, in the same column, a box "Pending invitations" lists each player the team invited: avatar, callsign, "invited by candido.herzog 2 days ago; expires in 5 days". |
| As in the proposal | Markup, data, and look of the proposal, as a member sees it. Not taken over: Revoke and the invite form for the captain and admins. |
| Times | Relative times follow the proposal's rule: rounded to the nearest minute, hour, or day; one day is "yesterday"; a time ahead says "in …". The roster's last logins use the same rule. |
| Heading | Above the box, like the other sections on this page. |
| Agreed | By the user on 2026-10-25. |
| For the app | Relative times in the app since 2026-12-15: both are the `age` style, which writes a time ahead as "in 3 h", "tomorrow", "in 5 days" (`DateTimeFormatter::age()` and `assets/lib/local_time.js`, which count days as before). A time keeps to one line. The avatar before each player since 2026-12-16 (`components/avatar.html.twig`). |
| Checks | `design/_tools/test_pages.py`; in the app `TeamInvitationsFragmentTest`, `DateTimeFormatterTest`, `local_time.spec.ts`, `lazy_parts.spec.ts` |

## Team page: About the team (2026-10-25)

Taken over from [`design/proposals/daylight-data-2`](../proposals/daylight-data-2/README.md),
agreed with the user on its own.

| Point | Decision |
|---|---|
| What | "About the team" lists, label beside value: Captain (with the uploaded picture), Founded, Members, Joining ("Invite only: players join when the captain invites them"), Rating with rank image and "rank 1 of 16", Activity with how it is counted, Last match with its age ("27 Sep 2 h ago"). Below a line, the team's description with its formatting (bold, headings, a list). |
| As in the proposal | Markup, texts, and look; the rating number is bold here. The top row splits 7 : 5, so About is wider than Statistics and the invitations; the record pie still stands beside its numbers there. |
| Data | This mockup keeps its own founding date (12 Mar 2019) and activity (4.20); the description is the proposal's. |
| Heading | Above the box, like the other sections on this page and on the home page. The user chose this on 2026-10-25 over the proposal's heading inside the box: one pattern on every page, the headings form the page's outline at its left edge, and the box stays a plain surface. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page: recent matches (2026-10-25)

Taken over from [`design/proposals/daylight-data-2`](../proposals/daylight-data-2/README.md),
agreed with the user on its own.

| Point | Decision |
|---|---|
| What | Below the roster, "Recent matches (15)": newest entry first, with a line that says why ("Numbers count up as matches are entered …"). Each row: number, played, the result from the team's side ("Won 5:3 against Leffler-Stark", "1st of 3 with …"), the rating change or "not rated", and when and by whom it was entered. A match entered more than a week after it was played is tinted and tagged "Entered 12 days after the match". "No." and "Played" are sort links; 10 matches per page. |
| Phones | Rating and Entered hide; the change and "entered … by …" move under the result, and the played time wraps after the date. |
| As in the proposal | Markup, texts, and look; the late tint and tag use Daylight's warning colours, the values the proposal names as tokens. Team names in the list only keep a hyphen together ("Leffler-Stark"), so long names wrap and the table fits a phone. |
| Data | The team's 15 matches fit this mockup: 9 won, 2 drawn, 3 lost, and the rating line of the home page (`TEAM_HISTORY` in `_tools/data.py`, numbers in entry order, #15, #20, #21 as in the match list). Times read in UTC, as everywhere here. |
| Sorted by date played | Taken over the same day: see "Team page: matches sorted by date played". |
| For the app | The list itself is in the app. Phones since 2026-12-11, on the team and the player page (`components/match_list.html.twig`): the change and "entered … by …" stand under the match, and the list no longer scrolls at 320 px. The app's boxes leave 220 px for the list at 320 px, too little for a column "Played"; the date stands under the match too, so a phone has no heading to sort by date played. Here too since 2027-01-01 (the user). Found while checking: the line between rows broke off at each row's heading (player list, roster, match lists, opponents); it runs through now (`_tables.scss`). Check: `tests/e2e/min_width.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` (the data adds up; the list's rows, late tag, sort heading, paging, phone line) |

## Team page: rating (2026-10-25)

The section the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal has as
well, taken over the way the website shows it, as the user asked ("so wie auf live").

| Point | Decision |
|---|---|
| What | Below Recent matches, "Rating": the rating line of "Your team" on the home page (the sentence above the line, four sizes), then "Every match with its rating change (15)", folded: every match, most recently played first, with Played, Match, Change, and Rating after. A late entry says "Entered 12 days after the match"; a match that is not rated says "Not rated". In narrow boxes the date moves under the match, below 24rem each match takes the full width (the home page's ledger rules). |
| Not as in the proposal | The proposal puts the sentence beside the line on wide screens; the website and the home page keep it above, so the line looks the same everywhere. |
| Heading | Above the box, like the other sections here (the website puts it in the card's header). |
| Known difference | The dates under the line keep the year ("2 Aug 2026"); the website leaves this year's out ("25 Feb"). The same holds for the home page's line. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page: record against each opponent (2026-10-25)

The section the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal has as
well, taken over the way the website shows it, as the user chose.

| Point | Decision |
|---|---|
| What | Below Rating, "Record against each opponent" with the line "Official two-team matches, the same as in the statistics." One row per opponent, most matches first, then by name: W, D, L (spelled out for screen readers), Matches, the rating change with arrow, sign, and colour, and the last meeting ("19 Sep won 4:2", "6 Sep drawn 2:2"). A footer row sums it up: "8 opponents", 9, 2, 3, 14, +60. On phones Matches and Last go. |
| Not as in the proposal | The proposal says "Rating change", "Last meeting", and "draw", and sets the names bold; the website says "Change", "Last", and "drawn", in the regular weight. |
| Heading | Above the box, like the other sections here; the table is the box, so there is no second frame as in the website's card. |
| Data | Computed from `TEAM_HISTORY`, so the rows add up to Statistics and the rating line. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page: the head (2026-10-25)

Taken over the way the website shows it to a member, as the user chose over the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's head.

| Point | Decision |
|---|---|
| What | The team's picture (64 px, the demo picture from the proposal) beside the name, with rating, rank, and members below it. The member's actions: "Leave Team" (outline) and "Message the team", the one main action, in that order, as `_actions.html.twig` has them. Beside the name on wide screens, below it when there is no room (`components/_page-actions.scss`). |
| Not as in the proposal | No "Team" above the name, no "Your team" tag, and the website's button texts ("Message team" and "Leave team" in the proposal). |
| The line under the name | With the proposal's sizes, not the website's (the user, 2026-10-25: the website's are slightly off): a 32 px rank image and the rating at 1.5rem, bold, in ink; rank and members in the muted body text, all on one centre line. |
| Known difference | The reference's page titles are larger than the website's, on every page. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page for visitors (2026-10-25)

Agreed with the user on its own: `team-visitor`, the team page for someone who is not
logged in, as the website and the [`daylight-data-2`](../proposals/daylight-data-2/README.md)
proposal both show it.

| Point | Decision |
|---|---|
| What | The same page as `team`, with "Log in" in the header instead of the inbox and the avatar; no actions in the head, no "Pending invitations", and nobody marked "You" in the roster. The website loads those parts only for logged-in viewers. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Page header as on the website (2026-10-25)

Agreed with the user on its own: the header of every page, taken over the way the website
shows it (`templates/base.html.twig`, `themes/_daylight.scss`), rather than as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal or this mockup had it.

| Point | Decision |
|---|---|
| Brand | The app's owl (`assets/images/owl-favicon.svg`) on a white disc, then "BZOWL". It replaces this mockup's own owl mark and "Owl League" in the band; page titles and the footer keep the league's name. |
| Entries | News, Teams, Matches, Seasons, Players. Seasons is new here (no page yet, the link goes nowhere); Servers left the band, as on the website. |
| Desktop | From 1024 px the entries follow the brand on the left; the account stays at the far end. |
| Phones and tablets | The tab bar keeps the four main entries; its fifth slot, "Menu", opens every entry as a sheet above the bar, with a scrim behind it. Rendered as `mobile/menu-open.png`. |
| Login | "Login", as the app's translation says (the user's choice in the proposal's review). |
| Signed in | Stays inbox and avatar, as agreed for Daylight before. The website still shows "Hello player1! (Logout)" there on desktops, and its menu adds "PM" and "Server Tracker": a separate point, settled in "Header: Server Tracker stays in the menu" (2026-12-15). |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page for its captain (2026-10-25)

Agreed with the user on its own: `team-captain`, taken over the way the website shows it to
the captain (`_actions.html.twig`, the roster, `_invitations.html.twig`), not with the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's invite form.

| Point | Decision |
|---|---|
| What | The head offers "Edit" (the one main action), "Message the team", and "Deactivate" in red, a little apart, since the team has matches. The captain's own row says "You"; every other member has "Remove from team", named for screen readers ("Remove vhackett from team"). Each pending invitation has "Revoke". |
| Kept from the team page | The line under the name with the proposal's sizes, and the Rating section with the rating line, as on the member's page (the user asked to keep both). |
| Not as in the proposal | No "Invite a player" form: the website invites from a player's page. |
| Phones | The roster with Remove is wider than its box below about 30rem and scrolls inside it. Table frames are positioned now, as the app's `.table-wrapper`, so their hidden headers stay inside and the page itself never scrolls sideways. |
| Wide roster | Marked as on the website since the same day: see "Wide tables as on the website". |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Wide tables as on the website (2026-10-25)

Agreed with the user to remove the known difference noted for the captain's page.

| Point | Decision |
|---|---|
| What | Every page loads `js/scroll-region.js`, a port of `assets/controllers/scroll_region_controller.js`: while a table is wider than its frame, the frame is a tab stop (`role="region"`, named by the caption), so the arrow keys scroll it, and the existing edge shadows show the side with more. A table that fits is no tab stop. Never changed while the frame has focus. |
| Where it shows | At 320 px the team pages' roster, recent matches, and opponents and the player list; at 390 px only the captain's roster with Remove; none on desktops. These tables scrolled before as well, without a sign. Since 2026-10-31 the roster fits at 320 px ("Roster: 17 members and a long callsign"). |
| Specimen | Keeps its drawn states ("Wide table"); it does not load the script. |
| Checks | `design/_tools/test_wide_tables.mjs` in the Playwright container: tab stop and name, the shadows at both ends, arrow keys, and no tab stop where the table fits. |
| Agreed | By the user on 2026-10-25. |

## Team page for an admin (2026-10-25)

Agreed with the user on its own: `team-admin`, taken over the way the website shows it to an
admin outside the team, without the [`daylight-data-2`](../proposals/daylight-data-2/README.md)
proposal's invite form.

| Point | Decision |
|---|---|
| What | As the captain's view: "Edit", "Message the team", and "Deactivate" in the head, "Remove from team" for every member but the captain, "Revoke" on each invitation. The header shows `admin`, and nobody in the roster is marked "You". |
| Not shown | On a team anyone may join, the website offers an admin without a team "Join team" as the main action; Treutel-Olson takes invitations only. |
| Kept from the team page | The line under the name with the proposal's sizes, and the Rating section with the rating line. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team page: matches sorted by date played (2026-10-25)

Agreed with the user on its own: `team-sorted`, the member's team page after a click on
"Played", from the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal.

| Point | Decision |
|---|---|
| What | The list shows the most recently played match first (#21, #20, #15 … #5; the late #6 moves to page 2). "Played" is the active heading with its arrow and `aria-sort`, and a second click would turn it round; "No." is a link back to the entry order. Paging keeps the order. |
| The line above the list | As in the proposal, it says the order it shows: "Most recently played first. Numbers count up as matches are entered; sort by number to see what was entered last." |
| Not as on the website | The website keeps "Newest entry first …" when sorted by date played, which is wrong there: one to fix in the app. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team edit (2026-10-25)

Agreed with the user on its own: `team-edit`, taken over as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it, not as the
website has it today.

| Point | Decision |
|---|---|
| What | Breadcrumb "Teams / Treutel-Olson / Edit" and the title "Edit Treutel-Olson"; four sections: Team (name up to 30 characters, 50 since 2026-10-26; captain picked from the members), Joining (two choice cards, Public or Invite only), Picture (the current one, replace it, remove it; pictures stay on this site), Description (Markdown, optional, with a preview beside it on wide screens and below it on phones; a picture from another website is named, not shown). "Save" is the one main action, "Cancel" a link back to the team page. The captain's and the admin's "Edit" lead here. |
| Why the proposal | It follows the Daylight rules (breadcrumb, optional in words, Cancel as a link) and holds two wishes from the user's review of the proposal: no logo link, a preview of the description. |
| Breadcrumb | Every page's breadcrumb now centres its items as the app and the proposal do, so the current page shares the links' line. |
| For the app | Done (2026-12-10) except the preview: the breadcrumb and "Edit Treutel-Olson"; the four sections in boxes of their own with the reference's labels and hints ("optional" in words on the two optional fields, through `form_row(…, {optional: true})`, so other forms are unchanged for now); "Joining" as two choice cards; "Save" and a quiet "Cancel" link (`.btn--quiet`); no logo field (the column and its values stay). `templates/pages/team/edit.html.twig`, `TeamEditType`, `_forms.scss`, `_buttons.scss`. The preview since 2026-12-11 ("Team edit: the preview follows the typing"). "Optional" in words and Cancel as a quiet link on every form since 2026-12-12 (the form theme marks every field that may stay empty, except tick boxes; checks: `FormThemeTest`, `CancelLinkTemplateTest`). The same sections on creating a team since 2026-12-12 ("Create a team", no logo link there either, no preview, as the team has no address yet); joining is the two cards there too, so a new team can be invite-only (before, the box had to be ticked). Checks: `TeamCreatePageTest`, `theme_contrast.spec.ts`. Checks: `tests/Application/TeamEditPageTest.php`; `tests/e2e/team_create.spec.ts` now waits for the team page after Save, since the edit page's title names the team too. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team edit with an error (2026-10-25)

Agreed with the user on its own: `team-edit-error`, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it.

| Point | Decision |
|---|---|
| What | After saving a name another team has: a red summary on top, "1 problem needs your attention", with a link to the field; the field keeps the name typed, gets the red border, and says "“Leffler-Stark” is already a team. Choose another name." before its hint. The field points to both (`aria-invalid`, `aria-describedby`). |
| The summary's links | Changed on 2026-12-10: each link is the field's label, then the field's own message unchanged, "Name: “Leffler-Stark” is already a team. Choose another name." (was "Name: choose a name no other team has"; the match form and the design system's sample lowercased the message, now they keep it as it is). Reviewers (writer, accessibility, Symfony) and seven players chose this 9 of 10 over a second, shorter wording (the captain) and over the message alone: one text for one problem, as the [GOV.UK error summary](https://design-system.service.gov.uk/components/error-summary/) asks, and the label tells "Team 2" from "Team 3" under the same rule. |
| Focus | Changed on 2026-12-10: the summary has the focus after a refused save, for field errors too (8 of 10; the captain and the player with protanomaly wanted the first field), as GOV.UK and the NHS service manual do; it says first how many problems there are. It was the first field with an error. The rule "Errors at the field" says so. |
| Why | The Daylight rule for errors: the message at the field names the fix, a summary sits on top. |
| For the app | Since 2026-10-26 the website refuses a name another team has, and the error stands below the field, framed in red and tied to it (see "Errors at the field"). Since 2026-12-10 it says the reference's "“Leffler-Stark” is already a team. Choose another name." (was "Another team already has this name.", which named no fix): `src/Validator/TeamNameTaken.php` in place of Symfony's unique check, which quotes with straight quotes only; the database still compares the names. Checks: `tests/Validator/TeamNameTakenValidatorTest.php`, `TeamNamePageTest`. Since 2026-12-10 the summary on top lists every field error on every form as a link to its control, the label, then the field's own message ("Name: “Leffler-Stark” is already a team. Choose another name."); a field in a row of a list carries the row's number ("Team 2: …"). `FieldErrorAttributesExtension::fieldErrors()`, the theme's `form_errors` block; checks: `TeamEditPageTest`, `MatchFormPageTest`, `tests/Form/FormThemeTest.php`. Since 2026-12-10 the summary has the focus on every form, for field errors too (`summary_has_focus`; no field carries `autofocus` any more, so the picker's own autofocus code went). A link jumps to its field with room above for the label: `scroll-padding-top: 5rem` on `html`, as the reference. On the team edit page the column's gap spaces the summary, as the reference (it had 56 px below it, the reference 32 px). Checks: `FormErrorsPageTest`, `tests/e2e/form_errors.spec.ts`, `tests/e2e/messages.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |


## Team deactivate (2026-10-25)

Agreed with the user on its own, after three independent reviews (UX, accessibility, Symfony)
and a mockup: `team-deactivate`, the website's table of the team with the consequences from the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal.

| Point | Decision |
|---|---|
| What | Breadcrumb "Teams / Treutel-Olson / Deactivate" and the title "Deactivate Treutel-Olson?". Below it the website's table: Name, Rating with its rank image, Members, named for screen readers ("The team you are about to deactivate"). Then "What happens": every member by name, captain first; the captain loses the role; the team leaves the team list and its page closes; its 15 matches and every rating stay; the pending invitation can no longer be accepted; only an admin can reactivate it, with a new captain. A note says why it is deactivated, not deleted. "Deactivate Treutel-Olson" in red, "Cancel" a link back to the team page. The captain's and the admin's "Deactivate" lead here. |
| Only sentences that hold | The proposal's "The team moves to the inactive teams" and "Its page stays readable for everyone" are left out: the website has no list of inactive teams, and a deactivated team's page is not found. They can come back with the proposal's `teams-inactive` and `team-deactivated`, each agreed on its own. Revised the same day: the page stays readable, see "Deactivated team". |
| The invitation line | Kept as the target, and true on the website since the fix of 2026-10-25: deactivating deletes the team's open invitations, and an accept already on its way is refused. Whoever still ends up on the team can leave it (see "Home page: your team was deactivated"). |
| Numbers | 15 matches, as the team page lists them (the proposal says 14). Rating and Members are right-aligned as in every Daylight table; the website aligns them left. |
| Red | As on the website and in the proposal; the rule covers it since the same day: see "Red for deactivate". |
| Phones | Since 2026-12-13 "Cancel" starts at the edge of the buttons on every form, also on a line of its own (before, indented by the link's padding). In the app a long team name in the table takes a second line, so Rating and Members stay in view at 320 px. Check: `min_width.spec.ts`. |
| Long names | The red button takes as many lines as it needs to show a long team name in full, four or more too (the user, 2026-12-13, over a short "Deactivate team", which would not name the team): at 320 px the box had cut it off. With "Leave {team}" it is the only button that may (`.btn--wrap`, before `.your-team__leave`). Check: `min_width.spec.ts`. |
| For the app | Before, the website had one card, "Deactivate team from the list", with a question, the table, a red "Deactivate team" and a Cancel button: no breadcrumb, no consequences. Since 2026-12-10 it is the reference: breadcrumb, "Deactivate {team}?", the table (the name as the row's heading, Rating and Members on the right, as every table's `col-num` now), and "What happens" with only the lines that hold in the app (`TeamDeactivationService`): the members by name, captain first, each a link; the captain loses the role; the team leaves the list; its matches stay, counted; the open invitations by name; only an admin reactivates it, with a new captain. Then the reason, a red "Deactivate {team}", and a quiet Cancel, in one column of 48rem. Lines for one member, several invitations, or none follow the reference's wording in ICU plurals; a line with nobody to name is left out. "Its page stays readable for everyone" since the same day, with "Deactivated team". The table's cells have the reference's padding since 2026-12-12 ("Headings, cards and tables in the app"). Checks: `TeamDeactivatePageTest`, `tests/e2e/team_deactivate.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Home page: your team was deactivated (2026-10-25)

New in this reference, not from a proposal: the way out for a player who is still on a
deactivated team (a join in the very moment of deactivating, or older data). Three drafts and
today's state were shown with phones, tablet, and desktop in Daylight and Dark; three
independent reviews (UI design, frontend, Symfony) all chose the plain one, with changes:
`home-team-deactivated`.

| Point | Decision |
|---|---|
| What | "Your team" shows one sentence, "Treutel-Olson has been deactivated. It no longer plays in the league. Leave it, then you can join another team or start your own.", and the button "Leave Treutel-Olson" (outline). It leads to the leave page, whose Cancel leads home. |
| Not chosen | The team name with an amber notice inside the box: that notice is the frame's "Could not load your team", so it would read like a loading error, and in Dark it is grey. The full block with numbers and the notice: the numbers say the team still plays, and its rank is wrong. |
| No numbers | A deactivated team is in no ranking, so the block has no rating, record, rating line, or last matches. "Latest results" marks no row as "Your team". Since its page stays readable, the name in the sentence is a link instead of bold ("Names are links", the user, 2026-11-06). |
| Long names | A team name has up to 50 characters (30 until 2026-10-26). So this button may wrap (`.btn--wrap`, since 2026-12-13 shared with "Deactivate {team}") and the sentence breaks a long name; other buttons do not wrap. Checked at 320 px with "Pfannerstill-Hackett-Schneider". |
| For the app | Built with the fix: `HomeController::yourTeam`, `templates/pages/home/_your_team.html.twig`, `.btn--wrap` in `assets/styles/components/_buttons.scss`; the home page's no-JavaScript note also leads to the leave page. |
| Agreed | By the user on 2026-10-25 ("follow the recommendation"). |
| Checks | `design/_tools/test_pages.py` |

## Red for deactivate (2026-10-25)

Agreed with the user on its own, after `team-deactivate`.

| Point | Decision |
|---|---|
| What | The rule "Red means delete or error only" becomes "Red means delete, deactivate, or error only", in `docs/design/daylight.md` (main action, status in words, the palette, the record pie), `docs/patterns/add-scss-theme.md`, and this reference's `system.json`. |
| Why | Deactivating cannot easily be undone: every member loses the team, and only an admin can bring it back with a new captain. The website and the proposal already draw "Deactivate" red, on the team page and on its confirmation. A red button for actions with serious consequences that are hard to undo is common practice, for example the [GOV.UK warning button](https://design-system.service.gov.uk/components/button/#warning-buttons). |
| Not changed | Every other action stays tangerine or an ultramarine outline; a rating fall stays plum. |
| Agreed | By the user on 2026-10-25. |

## Deactivated team (2026-10-25)

Agreed with the user on its own: `team-deactivated`, the page of a deactivated team, readable
for everyone, as the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal
draws it, seen by an admin.

| Point | Decision |
|---|---|
| What | Night Shift, deactivated on 3 Aug by its captain then. The head shows the initials (no picture), "Deactivated", the last rating, and "not ranked"; an admin gets "Reactivate". A notice says what stays: the 6 matches, in the history and in other teams' ratings. About the team: status with date and by whom, founded, "none: deactivating removed all 5", the last rating "not ranked while deactivated", the last match. Then the team page's sections: statistics, an empty roster that says why, all 6 matches (no page links for one page), the rating line with every match under it, and the record against each opponent. |
| Why readable | Match lists, season tables, and the record against opponents link to every team. A page that answers "not found" leaves dead ends and old results that cannot be checked. |
| Breadcrumb | "Teams / Night Shift", without an "Inactive" level (the user). |
| The deactivate page | Says so again: "The team disappears from the team list." and "Its page stays readable for everyone." |
| Sections | As on the Daylight team page (rating with the folded list, record as on the website), not the proposal's panels. |
| For the app | Until 2026-12-10 `TeamController::show` answered 404 for a deactivated team, for admins too. Since then the page is readable for everyone: "Deactivated" and "not ranked" in the head, the notice (its matches counted), About with Status, Founded, Members "none", Last rating "not ranked while deactivated", and Last match, the roster saying why it is empty, then the matches, rating line, and record as on every team page. An admin's actions frame offers only "Reactivate", to the reactivate page; no invitation parts load. Since the same day deactivating records when, by whom, whether they were the captain then, and how many members it removed (`TeamEntity::$deactivatedAt` and its three neighbours, cleared on reactivating), so Status reads "Deactivated on 3 Aug, by Łukasz.W, its captain then" and Members "none: deactivating removed all 5"; teams deactivated before have no record and show "Deactivated" and "none" alone. Someone still on a deactivated team (a join in the moment of deactivating) is shown as a member, never "none". Not yet: "An admin" is not a link, since the app has no Contact page. The home page's "Your team" links the name since the same day. Checks: `TeamDeactivatedPageTest`, `HomeYourTeamFragmentTest`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Team reactivate (2026-10-25)

Agreed with the user on its own: `team-reactivate`, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it, not as the
website has it today.

| Point | Decision |
|---|---|
| What | Reached from the deactivated team's "Reactivate". Breadcrumb "Teams / Night Shift / Reactivate", the title "Reactivate Night Shift", and a lede: a team needs a captain, a player without a team becomes its first member. One section, "New captain": the player picker, required and empty at first, offering only players without a team (shown with "b" typed); its hint says how many there are ("3 right now"). "Reactivate" is the one main action, "Cancel" a link back to the team's page. |
| Why the proposal | One team per page, the one the admin is looking at, so neither a wrong team nor a preselected player slips through. It follows the Daylight rules (breadcrumb, Cancel as a link, "captain" as on every other page) and reuses the picker of the message form. |
| Kept from the website | Only players without a team are offered (`TeamReactivateType`), which the review of the proposal praised. |
| For the app | Until 2026-12-10 the website had one page for every team, "Reactivate a team", reached from the team list: a list of deactivated teams, "New team owner" with the first player already chosen, "Reactivate team", and no Cancel. Since then the deactivated team's "Reactivate" leads to `/teams/{id}/reactivate`, as the reference: breadcrumb, "Reactivate {team}", the lede, "New captain" with the player picker (one choice, empty at first, only active players without a team; the list closes after the choice), "Reactivate", and a quiet Cancel to the team's page. The hint gives a count, "Only players without a team: 37 right now.", not the names, since the league has dozens (the experts split 2 to 2 on 2026-12-10 between a count and names up to five, the accessibility vote naming the count second; decided by the user the same day: the count). Since 2026-12-11 the old page and the admins' button to it on the team list are gone; deactivated teams have their own list. Checks: `TeamReactivateTeamPageTest`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Teams: Active and Inactive tabs (2026-10-25)

Agreed with the user in two steps: teams without a match in the last 45 days leave the
ranking for an "Inactive" tab, and deactivated teams stand there too, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it (`teams`,
`teams-inactive`).

| Point | Decision |
|---|---|
| What | The team list has Daylight's folder tabs, "Active 16" and "Inactive 7". **Active** ranks the teams that played in the last 45 days, or were founded in them; Test User Team and TS User Team, which never played, move out, so the ranks close up (Abbott, Dach and Marquardt is 10th). **Inactive** lists the others by most recent match, never played last: last rating (not ranked), last match with its age or "none · founded …", members, and the status "Inactive" or "Deactivated" with the date. A deactivated team is muted and leads to its readable page. On phones the facts move under the name. Each tab has a line that says what it holds. |
| Why | A rank without matches says nothing: two teams that never played stood at 6th. The user's review of the first round asked for active teams by default and inactive ones on request. Ranking lists elsewhere do the same, for example chess rating lists, which leave out players without a rated game for a year. Nothing is lost: a match makes a team active again. 45 days is the window the website already uses for activity. |
| Deactivated teams | In the Inactive tab with a tag and the date, not behind a separate "Show deactivated teams" link, which is gone. Revised the same day: see "Deactivated teams in their own list". |
| Not taken over yet | The proposal's Active tab also has a "Last match" column, a "Your team" marker, and a "Not ranked yet" group for new teams; each is its own point ("Last match" since the same day). "Not ranked yet" is put off for later by the user the same day (four of five players asked for it); until then a new team stays in the ranking at the start rating, as on the website. Decided on 2026-12-11: it stays so for good, a team is ranked from its founding; there is no "Not ranked yet" group (the user). |
| For the app | Until 2026-12-10 the website listed every team that is not deactivated in one table. Since then the team list has the folder tabs "Active n" and "Inactive n" (`/teams`, `/teams/inactive`, `.folder-tabs`), split by `ActivityScore::isCurrent` (a match of any type or the founding in the last 45 days). Active ranks with "#" (equal ratings share a place), Inactive lists the others most recent match first, never played last, with Last rating, Last match ("none · founded …"), and Members; both are ranking tables that stay tables on phones, the facts under the name. The team page and "Your team" on the home page rank among active teams only and say "not ranked" otherwise. The age of the last match ("2 h ago") and the Active tab's "Last match" column since 2026-12-11. The kicker "League table" since 2026-12-12; deactivated teams have their own list since 2026-12-11. Not taken from the cleanup review: Messages' Inbox/Sent still use their own `.folder-link`, not the folder tabs (its own point); the list and the team page each filter the active teams themselves (one shared standings class would be the next step). Checks: `TeamListTabsPageTest`, `ActivityScoreTest`, `TeamServiceTest`, `tests/e2e/min_width.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Deactivated teams in their own list (2026-10-25)

Agreed with the user after five players (captain, paused team, new player, admin, veteran)
reviewed the tabs: deactivated teams leave the Inactive tab for a list of their own,
`teams-deactivated`.

| Point | Decision |
|---|---|
| Why | All five players found the Status column empty of meaning ("Inactive" on a tab called Inactive), and three said a deactivated team at the top makes a paused team look next in line to be deactivated. |
| Inactive tab | Six teams ("Inactive 6"), without the Status column; on phones the line under the name drops the repeated "inactive ·". A link under the tab, "Deactivated teams (1)", leads to the new list. |
| The new list | Breadcrumb "Teams / Deactivated teams", a lede (no members, not ranked, pages and ratings stay, only an admin reactivates from the team's page), then Team, Last rating, Last match, and the date it was deactivated. Each team leads to its readable page. |
| Why a link | Admins still find the teams to reactivate, and a third tab would give something rare as much weight as Active and Inactive. One public page, the same for every viewer. |
| For the app | Until 2026-12-11 deactivated teams were listed only on the admins' old page "Reactivate a team", behind a button on the team list. Since then `/teams/deactivated` is the reference's list for every viewer: breadcrumb, lede, Team, Last rating, Last match, Deactivated, most recent match first, a ranking table that stays a table on phones with "deactivated 3 Aug · last match 12 Jul" under the name. Under the Inactive tab, "Deactivated teams (n)" links to it when there are any. Teams deactivated before the app recorded it say "not recorded" in the Deactivated column and leave it out under the name. The old page, its form, and its button are gone; an admin reactivates each team from its page. The Teams menu item is now marked on the Inactive tab and on this list too. Opened without any deactivated team (a bookmark after the last reactivation), the page says "No team is deactivated right now." instead of the lede and table. Not yet: "an admin" is not a link, as the app has no Contact page. Not taken from the review: the lede keeps the reference's "They have no members", though someone who joins in the moment of deactivating stays on the team (rare; that team's page shows them); the list loads ratings and last matches of all teams, as the team list does; no e2e run checks a reactivate form at 320 px any more, since the dev data has no deactivated team. Checks: `TeamDeactivatedListPageTest`, `TeamReactivateTeamPageTest` (the busy button, from the old page's test), `tests/e2e/min_width.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## "An admin" links to Contact (2026-10-25)

Agreed with the user on its own, an idea of the admin in the player review.

| Point | Decision |
|---|---|
| What | Where players read that only an admin can reactivate a team, "an admin" links to Contact: in the lede of `teams-deactivated` and in the notice on `team-deactivated`. |
| Why | Players learn whom to ask, so the question reaches the league without a detour. |
| Not on | `team-deactivate`: only the captain or an admin sees that confirmation, and it keeps its one red action without extra links. |
| For the app | Waits for a Contact page: the app has none yet. Decided by the user on 2026-12-11: Contact comes later as CMS content, and not straight into the navigation; "an admin" links to it once it exists. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Teams: the last match on the Active tab (2026-10-25)

Agreed with the user on its own, the wish of all five players in the review, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it.

| Point | Decision |
|---|---|
| What | A "Last match" column between Activity and Members: the date and, below it, its age ("27 Sep", "2 h ago"). On phones the line under the name says "8 members · last match 27 Sep" instead of the activity, which stays on wide screens. |
| Why | Captains pick opponents by who plays now, and "2 h ago" says that better than "2.00"; a team also sees how close it is to the 45 days. The Inactive tab shows the last match the same way. |
| Phones | With a long name the date can take a third line. |
| For the app | Since 2026-12-11 the Active tab has the "Last match" column between Activity and Members (the date, as on the Inactive tab), and on phones the line under the name reads "8 members · last match 27 Sep". A team founded in the last 45 days that has not played yet shows "none · founded …" and "8 members · no match yet", as the Inactive tab. Active, Inactive and Deactivated share the cell (`pages/team/_last_match.html.twig`). The age stands below the date since the same day, on all three lists, and beside it in "About the team" (`components/date_with_age.html.twig`, the `age` style of `time_tag`): it counts as "Last seen" does, by calendar days, but stays an age after a week ("13 days ago", from 60 days on "2 months ago", from 365 on "1 year ago"). Seen in the screenshots, not from this point: at 320 px a teamless player's Join column leaves long names so little room that they break inside words. Checks: `TeamListTabsPageTest` (including that the team page names the same last match). |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py`, including that every active team played in the last 45 days and that the team page names the same last match. |

## Teams: Activity explained (2026-10-25)

Agreed with the user on its own, after four of five players in the review could not read
"Activity 2.00".

| Point | Decision |
|---|---|
| What | The Active tab's lede ends with "Activity counts the match minutes of the last 45 days, divided by 15: one 30-minute match makes 2.00." It shows only on wide screens, where the Activity column is; phones show the last match instead. |
| Why not a tooltip | The proposal puts the explanation in a tooltip on the column heading, which keyboard and touch users cannot reach; essential help belongs in visible text. |
| How | `.wide-only` hides text below the same 48em breakpoint as `.col-wide`. |
| For the app | Since 2026-12-11 the Active tab's lede ends with the sentence, its numbers from `ActivityScore` (45 days, 15 minutes). `.wide-only` (components/_tables.scss) uses the app's own switch for `.col-wide`, a container query of 37.5rem on `main`, which the table wrapper spans, so sentence and column always show together. Without active teams there is no table, and no sentence. Checks: `TeamListTabsPageTest`, `tests/e2e/team_list_activity.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` (the sentence), `design/_tools/test_teams.mjs` (shown on a wide screen, hidden on a phone, like the column). |

## Teams: the rank legend folded (2026-10-25)

Agreed with the user on its own, after three of five players in the review found it longer
than half the list on a phone; as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it.

| Point | Decision |
|---|---|
| What | "What do the rank images mean?" is folded on both tabs and opens with a tap or click. |
| Why everywhere | Folding only on phones would need a script; one click costs nothing on a wide screen. |
| Side effect | The link "Deactivated teams (1)" now sits right under the folded box, close to the list, which four of five players asked for. |
| For the app | Until 2026-12-11 the app had no rank legend. Since then both tabs show "What do the rank images mean?" folded under the table (`components/rank_legend.html.twig`, a `details` on a `.card`), with the 13 steps from "Rating 1900+" to "Rating below 800"; the empty Inactive tab has none, as agreed. The steps come from one place, `RankExtension` (`rank_steps()` for the legend, `rank_step()` for a rating), and one partial writes a rank image (`components/rank.html.twig`). Not taken from the cleanup review: one shared disclosure class with the quoted message (`.quoted`), which differs in radius and height; that is its own point. Checks: `TeamListTabsPageTest`, `RankExtensionTest`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Player page: the head and the facts (2026-10-25)

Agreed with the user on its own, the first part of `player` (another player's page, seen by
Løkke), taken over the way the website shows it (`templates/pages/user/show.html.twig`),
with two facts from the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal.

| Point | Decision |
|---|---|
| What | Breadcrumb "Players / player", then one card as on the website: the callsign with the country's flag and "Send message" in its head, the facts below: Team (a link), Activity (last 45 days), Matches played, Country, Timezone, Last login, Description. |
| From the proposal | The time where the player is, beside the time zone ("Europe/Berlin · 22:00 UTC+2 for them now"), and the last login ("20 min ago"), as on the roster: captains arrange matches across time zones and want to know who is around. |
| Not taken over | The proposal's head (rating, team, online now under a large name) and its "Joined". |
| Layout | The card uses Daylight's frame and the facts list of "About the team"; from tablets on, the labels get a wider column for the website's longer names. |
| Next | The sections below the card (statistics, recent matches, rating) come one at a time. |
| For the app | In the app since 2026-12-11, the last part being the time beside the time zone: the browser writes it and keeps it going (`zone_clock_controller.js`), as a time in the page would soon be wrong; without JavaScript the zone stands alone. Check: `tests/e2e/user_show.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Player page: statistics (2026-10-25)

Agreed with the user on its own, the second part of `player`, from the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal.

| Point | Decision |
|---|---|
| What | Below the card a section "Statistics", built like the team page's: the record pie, Won 1, Drawn 0, Lost 1 with their share, Official matches 2, and the note what counts ("Not counted: 27 Sep, 3 teams"). |
| Where | Below the card, not beside "About" as in the proposal, since the card is as wide as on the website. |
| Why | The website only says how often a player played, not how it went; the team page already has the same part. "Matches played 3" and "Official matches 2" fit: the note names the match that does not count. |
| For the app | In the app since 2026-12-11: the section below the card with the team page's record (`components/team_record.html.twig`), counted over the matches with the player in the line-up (`TeamFormService::getPlayerPageViewData`, `PlayerFormViewData`). Check: `UserShowPageTest`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Player page: recent matches (2026-10-25)

Agreed with the user on its own, the third part of `player`, from the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal.

| Point | Decision |
|---|---|
| What | Below the statistics "Recent matches (3)", "Matches with player in the line-up.", then the team page's list: newest entry first, No. and Played as sortable headings, each match with the team they played for ("Won 5:3 for Treutel-Olson against Leffler-Stark"), "Their rating" with the player's own change (+12, −20, "not rated"), and who entered it when. On phones the date, the change and the entry move under the result. |
| Data | Treutel-Olson's #7, #20, and #21 have player in the line-up: from 1200 to 1180 and on to 1192. They make the card's "Matches played 3" and the statistics' 1 won, 1 lost. |
| Why | The website shows no matches on a player's page; the list explains the numbers above it, with the parts players know from the team page. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py`, including that the list fits the card and the statistics. |

## Player page: rating (2026-10-25)

Agreed with the user on its own, the last part of `player`, after five players (captain,
paused team, new player, admin, veteran) weighed in: three for the line without a folded list,
two for the list as well.

| Point | Decision |
|---|---|
| What | Below the recent matches "Rating": one sentence how a player's rating moves ("only in rated matches with them in the line-up, against the other side's average player rating. It starts at 1200, like a team's.", as `docs/domain/matches.md` says), then the rating line from 1200 over 1180 to 1192. |
| Not taken over | The proposal's list of every match with its change, folded on the team page: "Recent matches" already shows each change and pages through all matches; with hundreds of matches the list would scroll without end on a phone. |
| Words | "with them in the line-up", the words of "Recent matches", not the proposal's "listed for". |
| Open, from the players | The current rating is not shown large anywhere (the card is the website's, without a rating; since the same day the card lists it, see "Player page: the rating in the card"); the rating after each match could go into the rows of "Recent matches" ("+12 → 1192"; done the same day, see "Player page: the rating after each match"); the rating line puts "1200 start" beside "now" and a date under the start point, not under the match (the same part as on the team and home pages; changed on 2026-10-26, see "Rating line: start on the left, the span in the note"). Each comes as its own point. |
| For the app | In the app since 2026-12-11: the section with the sentence and the line (`pages/home/_rating_line.html.twig`, the same part as on the home and team pages); each tooltip names the team the player played for. Check: `UserShowPageTest`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py`, including that "now" is the rating on the roster. |

## Player page: the rating in the card (2026-10-25)

Agreed with the user on its own, the first open point from the players' review of the rating:
three of five found the current rating only at the bottom of the page.

| Point | Decision |
|---|---|
| What | The card's facts get "Rating" right after "Team": the rank image and the number (1192), as "About the team" shows a team's rating. |
| Why there | The head stays as on the website; the rating stands where players look for a player's strength, beside team and activity. |
| For the app | In the app since 2026-12-11: "Rating" after "Team" (`components/rating.html.twig`), 1200 without a rated match. Found while checking: at 320 px the facts' labels took so much room that a value had 20 px; now the labels wrap in a column of at most 6.5rem on phones, as here (`_definition-list.scss`, the team page too), and the number, not the rank image, gives the line its baseline. Checks: `UserShowPageTest`, `tests/e2e/min_width.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py`, including that it is the rating on the roster. |

## Player page: the rating after each match (2026-10-25)

Agreed with the user on its own, the veteran's idea in the players' review of the rating.

| Point | Decision |
|---|---|
| What | "Their rating" in the player's recent matches says the rating each match led to: "+12 to 1192", "−20 to 1180"; on phones the same under the result. A match that is not rated stays "not rated". |
| Why | It answers "why is my rating 1192?" step by step, which two players wanted the folded list for; the list pages through every match and sorts by the date played. |
| How | One replay in played order gives the rating after each match, for this list and for the rating line, so the two always agree. |
| Team page | Unchanged: its folded list already has "Rating after". |
| For the app | In the app since 2026-12-11: `components/team_match.html.twig` (`change`, only where a row has a side, so only on the player page); on phones under the match. Checks: `UserShowPageTest`, `tests/e2e/min_width.spec.ts`. |
| Agreed | By the user on 2026-10-25. |
| Checks | `design/_tools/test_pages.py` |

## Rating line: start on the left, the span in the note (2026-10-26)

Agreed with the user after a review in several rounds; it changes the line on the home, team,
player, and deactivated team pages and in the specimen. Mockups: `var/mockups/rline-labels/`
and `var/mockups/rline-blind/`.

| Point | Decision |
|---|---|
| Problem | Three of five players misread the line: "1200 start" at the right end beside "now" read as an end point, and the first date under the left end (the start point) read as the date of the dip after it. |
| Rounds | Two variants (V1: words only; V2: start label left, dates in the graphic). All five players chose V2; the frontend and Symfony reviewers rejected it (dates inside the SVG cannot show in the viewer's zone, hidden tab stops, frozen text size, collisions) and preferred V1; the designer proposed V3. All five players then chose V3; both developers found it sound with changes, about a day of work. |
| Blind test | Six new players, who knew nothing of the review, read the website's line and V3 with the same data (two teams from the website, 8 and 80 rated matches, the same 240-unit size), half of them the website first. All answered correctly with both. Sure of their answers: 2.8 of 5 with the website at first sight, 3.7 with V3; each of the three who saw the website first doubted whether the left date meant the start or the first match, none of those who saw V3 first. Afterwards four of six preferred V3, though most preferred whichever they saw second. |
| What | The base line dashed, muted, 1.5 units. "1200" (bold) with "start" under it left of where the line begins, in a 44-unit room; the right strip (80 units) holds only the change and "now". No dates under the line; the note says "one step per match, in played order, 2 Aug to 26 Sep". Dots of radius 3 down to 8 units a step, so the team page keeps them at 320 px. The lowest number centred under its point unless it would reach into the left room. |
| Open | Five of six blind testers first read "↑ +31" beside the last point as the last match's change, with the website's line and with V3; only the sentence above settles it. Done the same day: see "Rating line: the change in the sentence only". |
| For the app | `RatingLineBuilder`: the left room (44), the right strip (80), the start label's x, no start-label collision rule; `RatingLineViewData`: `startLabelX` instead of `startLabelY`, `MIN_DOT_STEP` 8; the template: two texts for "1200" and "start", no date row, the note with two `time_tag()` calls using the real match times (the browser drops this year's year; no server rule), `white-space: nowrap` on them; the SCSS: the dashed base line, no `.rline__dates`; translations: `rating_line.to`, without `first` and `last`; tests: a rule and a unit test that the lowest number never covers "start", an e2e check that every label stays inside its SVG, `HomeYourTeamFragmentTest` and `RatingLineBuilderTest` updated. Done on 2026-12-11 as listed, with two differences: the note is one message with the two dates as parameters (`rating_line.note`, "one step per match, in played order, {first} to {last}"), not a separate `rating_line.to`; and the builder, not the template, places the lowest number (`low.labelX`, `low.anchor`). The base line is dashed 4 3 as the reference. Checks in the app: `RatingLineBuilderTest`, `HomeYourTeamFragmentTest`, `tests/e2e/rating_line.spec.ts` (every label inside its SVG and the lowest number clear of "start", home and team page, seven widths). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_rating_line.mjs` (every label inside its graphic and the lowest number clear of "start", on four pages at 320, 390, and 1280 px). |

## Rating line: the change in the sentence only (2026-10-26)

Agreed with the user on its own, the open point of the blind test.

| Point | Decision |
|---|---|
| What | The graphic no longer shows the change ("↑ +31"); the right strip holds only "1231 now". The sentence above keeps it: "From 1200 at the start to 1231 now (+31)". The tint above or below the base line still shows the direction. |
| Why | Five of six blind testers first read the number beside the last point as the last match's change, with the website's line and with V3. A clearer label ("+31 since start") does not fit the right strip at the smallest size. |
| Cost | Who looks only at the graphic compares "1200 start" and "1231 now" themselves. |
| For the app | Drop the change label and its position (`diffY`) from `RatingLineBuilder`, `RatingLineViewData`, and the template; the arrow's no-break space goes with it. Done on 2026-12-11: `diffLabelY`, `direction()`, the label and its arrow, and the `.rline__label--up` colour are gone; the right strip shows only "1221 now". Checks: `HomeYourTeamFragmentTest`, `RatingLineBuilderTest`, `tests/e2e/rating_line.spec.ts`. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Rating line: a tooltip per match (2026-10-26)

Agreed with the user on its own, the user's idea after the change left the graphic; built as a
mockup and checked by the frontend reviewer ("sound with changes", all applied). Mockup and
shots: `var/mockups/rline-tooltip/`.

| Point | Decision |
|---|---|
| What | On every rating line (home, team, player, deactivated team) each rated match has a tooltip: "#20 · Won 5:3 against Leffler-Stark · +14, now 1260", on the player's page "for Treutel-Olson". A ring marks the point. |
| How it opens | The mouse shows the step nearest to the pointer at once. A tap shows it; a finger sliding sideways moves from step to step (`touch-action: pan-y`, so vertical swipes still scroll). A touch outside the line (`pointerdown`, since phones often send no click for the page background), Escape, or a change of size (the visible line may swap) closes it. |
| Why a script | The browser's own tooltip on an SVG title comes late, looks different everywhere, and never opens by tap. |
| Data | One JSON array in `data-tips` on the figure, one text per rated match in played order; the build refuses a wrong count and the script stays off rather than show "undefined". No dates: written on the server they would show in UTC. The same HTML for every viewer. |
| Accessibility | The graphic stays hidden from screen readers and the steps are not focusable; the sentence above and the match list below carry the same facts (home: the last three, the rest one link away on the team page). The tooltip has a transparent border, so forced colours give it an edge; it sets only plain text. |
| CSP | The script positions the tooltip through the element's style object, which the CSP allows; no style attributes in the HTML. |
| For the app | A Stimulus controller with the same behaviour (`design/_tools/rline-tooltip.js`); on disconnect it removes its document listeners, the tooltip, and the ring, so a cached page never comes back with one open. `RatingLineBuilder` or the view data gives each step its number, result, change, and rating after; a server test checks the count. Watch the size of `data-tips` on the home page's frame for long histories. Done on 2026-12-11 on the home page and the team page (the app has no rating line on player pages yet): `rating_line_tips_controller.js`; `YourTeamViewData::$lineMatches` holds the rated matches in played order and the template writes one plain text per step with the existing result messages ("Won 5:3 against …", "2nd of 3 with …"). The change in a tip is the line's own step (from the step before, the start for the first), so it never says "±0" for a missing old rating. Checks: `HomeYourTeamFragmentTest` (count, text, order), `RatingLineTipsTest` (a lone result, a place among three), `tests/e2e/rating_line.spec.ts` (mouse, Escape, tap, inside its figure at 320 px, touch outside). Not tested in the app: the sliding finger and the change of size. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` (the texts, their count, the script on every page, the home link), `design/_tools/test_rating_line.mjs` (mouse, tap, sliding finger, touch outside, Escape, a change of size, the tooltip inside its figure at 320 px). |

## Own player page (2026-10-26)

Agreed with the user on its own: `player-self`, the player page seen by "player" themself, with
the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's two differences.

| Point | Decision |
|---|---|
| What | The same card, statistics, recent matches, and rating as another player's page; the title adds "You" (the roster's tag) after the flag, and "Edit profile" is the one main action instead of "Send message". The facts stay those of another player's page, the local time "for them now" included, as the proposal draws it. |
| Not as on the website | The website shows "Edit" and no "You". |
| Edit profile | Leads to `player-edit` since 2026-10-26. |
| For the app | In the app since 2026-12-11: the browser shows "You" after the flag (`you_label_controller.js`, as in the player list), the button says "Edit profile"; an admin's says "Edit". Checks: `UserShowPageTest`, `tests/e2e/user_show.spec.ts`. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Player page for an admin (2026-10-26)

Agreed with the user on its own: `player-admin`, the player page seen by an admin, with the
website's actions and the [`daylight-data-2`](../proposals/daylight-data-2/README.md)
proposal's box for the admin comments.

| Point | Decision |
|---|---|
| Actions | As on the website (`templates/pages/user/show.html.twig`, and in the proposal alike): "Edit" the main action, "Send message" an outline, "Delete" in red with the bin, a little apart. |
| Admin comments | A box of their own under the card, "Admin comments", with "Visible to admins only." and the text, before the statistics. The website lists them as one more row of the facts, unmarked. |
| Why a box | An admin sees at once that the text is private. A section of its own can load apart from the page later, so the shared page carries nothing for single viewers (the caching goal). |
| Data | The proposal's comment, with "Same forum account" for the forum's name. Another player's page and the own page show no comments. |
| Edit | Leads to `player-edit-admin` since 2026-10-26. |
| For the app | In the app since 2026-12-11: the box under the card, only when there are comments (the demo always has some); before, they were one more row of the facts. Check: `UserShowPageTest`. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Edit your profile (2026-10-26)

Agreed with the user on its own: `player-edit`, editing the own profile, a mix of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal and the website, so the
picture can be removed.

| Point | Decision |
|---|---|
| From the proposal | Breadcrumb "Players / player / Edit" and the title "Edit your profile"; three sections: Where you are (country, time zone), Picture, About you (profile text, plain text). Every field says "optional" and why it is there. "Save" is the one main action, "Cancel" a link back to the own page. |
| From the website | "Remove the current picture", as on "Team edit": the current picture, "Replace the picture", and the box to remove it. |
| Data | "player" now has a picture drawn for the demo (`design/_tools/demo/player.png`); it also shows in Treutel-Olson's roster. The country's empty choice is the app's "Here be dragons"; the time zones are listed by their names, as the profile shows them. |
| Username | Not here: the player cannot change their own name, as in the proposal. An admin can, so an inappropriate name can be changed (the user, 2026-10-26). The website does the same since 2026-10-26 (`PermissionEnum::USER_RENAME`). |
| Admin | An admin edits through the same form, with a section of their own on top (`player-edit-admin`, below). |
| For the app | Today the website has one card without a breadcrumb, the fields' own names ("Bio / Description", "Avatar Image", "Remove current avatar"), no "optional" and no hints, no current picture, "Save Changes", and a Cancel button. Done on 2026-12-11: breadcrumb, "Edit your profile", the three sections with "optional" and the hints, the current picture or the initial at the app's avatar size (as on the player page), "Save" and a quiet Cancel link (`templates/pages/user/edit.html.twig`, `UserEditType`, `profile.*` keys). Since 2026-12-13 its sections stand apart and are 48 rem wide at most, as here (`.sectioned-form`; `daylight_pages.spec.ts`). An admin's fields stand in an "Admin" section on top already; their texts follow "Edit a player as an admin". Checks: `UserProfileEditPageTest`, `UserFormPageTest`. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Edit a player as an admin (2026-10-26)

Agreed with the user on its own: `player-edit-admin`, the profile form as an admin sees it. The
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws none; the fields are
the website's (`src/Form/Type/UserEditType.php`).

| Point | Decision |
|---|---|
| What | Title "Edit player", breadcrumb "Players / player / Edit" back to the admin's view of the player. A section "Admin" first, with "Only admins see and change these fields.": Username, Account status (Active, Login disabled, Deleted), Admin comments. Below it the player's own form, unchanged, its texts still speaking to the player. |
| Why on top | Renaming, locking out, and notes are why an admin opens the form. The user wants admins to be able to change an inappropriate name. |
| Username hint | The website's, word for word, as the user asked: "Changing this will desync it from BZBB if locked." |
| New name and login | Every login sets the name back to the forum's (`src/Integration/BZFlag/Bzbb/BzbbAuthenticator.php`). That stays: no lock on the name. To keep a new name, an admin disables the login (the user, 2026-10-26). |
| For the app | On the website the three fields stand among the others, unmarked ("Hidden Admin Comments" at the end), and the status shows the enum's names ("ACTIVE"). Done on 2026-12-11: "Edit player", the "Admin" section first with its lede, Username with the website's hint, "Account status" (Active, Login disabled, Deleted) with its hint, "Admin comments" optional with its hint (`profile.*` keys, `UserEditType`). Check: `UserProfileEditPageTest::testAnAdminSeesTheirOwnSectionFirst`. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: the country with its flag (2026-10-26)

Agreed with the user on its own: the Country column of the table of all players, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it. The rest of the
player list follows point by point.

| Point | Decision |
|---|---|
| What | The Country column shows the flag and the country's name, as the team roster does. On phones, where the column is hidden, the line under the player names the country after the team. |
| Why | The profile form promises it ("Shown with its flag … in the player list"), and the player page shows the flag too. |
| Not as before | Daylight showed the two-letter code, or the flag with the code; that tag is gone from the generator and the CSS. |
| For the app | The website shows the flag right after the name, without the country's name and without a column. Done on 2026-12-11: a Country column with the 20 × 15 flag (empty alt text) and the name; on phones the line under the player says "team · country". The list became a table like the team list (`col-wide`, `row-meta`) instead of stacked cards; the old stacked-card hover tests moved to a match's results table. Checks: `UserListPageTest`, `UserCountryPageTest`, `tests/e2e/user_list.spec.ts`, `country_flag.spec.ts`, `table_wrapper.spec.ts`, `table_hover.spec.ts`. At 320 px it fits since "Last seen" (2026-12-11). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: the player's picture (2026-10-26)

Agreed with the user on its own: the Callsign column of the table of all players, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it.

| Point | Decision |
|---|---|
| What | The player's picture in the round avatar, as in the team roster; without one, the initial stands in. |
| Demo pictures | "candido.herzog" and "player", and from the proposal "Løkke", "Zoë_K" and "Mirabelle" (agreed on its own, 2026-10-26), so the list mixes pictures and initials as the proposal does. |
| Not yet | "Online now" keeps its initials; it is a point of its own. |
| For the app | Done (2026-11-13): the player list, the roster and the captain under "About the team" show the picture or the initial before the callsign (`components/avatar.html.twig`), 36 px, the captain 28 px. Checks: `tests/Application/PlayerPicturePageTest.php`, `tests/e2e/team_create.spec.ts` (a blocked picture keeps its box). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: the own row (2026-10-26)

Agreed with the user on its own: the viewer's own row in the table of all players, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it.

| Point | Decision |
|---|---|
| What | The tag "You" after the name and the tangerine bar on the left of the row, as in the team roster. The reference is seen by "player". |
| For the app | In the app since 2026-12-11: each row carries `data-user-id`, the header's account `data-viewer-id`, and `own_row_controller.js` adds the bar and "You" (the roster's `.your-team-label`); the table is the same HTML for every viewer. Once the header comes from the browser ("Header account: before the check"), its check names the viewer the same way. Checks: `UserListPageTest::testTheTableIsTheSameForEveryViewerAndTheAccountNamesTheViewer`, `tests/e2e/user_list.spec.ts`. Before: the browser adds the mark, so the page stays the same for every viewer (the caching goal). The website marks nothing. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: a player without a team (2026-10-26)

Agreed with the user on its own, after two rounds of independent players: the Team column of
the table of all players shows "no team" in grey, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it, and no team may
be named "no team".

| Point | Decision |
|---|---|
| What | "no team" in the muted grey of an empty value (`.no-value`), not a link. Before, Daylight showed a dash; the website shows "(teamless)" in ink. |
| First round | Five players (captain, member of a paused team, new player with English as a second language, admin, veteran) saw three variants blind: "no team" grey, "(teamless)" grey, "(teamless)" in ink. Four chose "no team" grey, the veteran "(teamless)" grey. All found the grey helpful; none read it as inactive or banned. Three briefly took "(teamless)" in ink for a team's name. |
| Second round | Asked by the user: how to tell it from a team really named "no team" (accessibility). Seven players, adding one with low colour vision and one with a screen reader, looked at the list with such a team, also in greyscale. All found it only when warned: in colour 4 of 5 sure, in greyscale 2 to 3, with a screen reader 1 from the row names. The grey and the link blue are almost equally dark (1.07:1), so without colour only the underline differs; a screen reader only adds "link". |
| Ratings | Average of seven (1 to 5): as it is 1.7, "(no team)" in brackets 3.0, an icon 2.4, no team may be named "no team" 4.4. All seven picked the name rule; four with the grey "no team" as it is. |
| Name rule | No team may be named "no team", whatever its case, spaces, or punctuation ("No Team", "noteam", "(no team)"). Then the words in the column cannot belong to a team. Also refused, decided by the user on 2026-10-26: "none" and "teamless". |
| For the app | The website refuses these names when a team is created or renamed (`TeamNameType`, list in `team.reserved_names`). The list itself still has to follow this page. Done on 2026-12-11: the Team column shows "no team" in `.no-value` grey, not a link; under the name on phones "No team · country". Check: `UserListPageTest::testAPlayerWithoutATeamReadsNoTeamInGrey`. |
| Later | A player asked whether the list can say if someone left a team or never had one; another suggested a "Without team" filter. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: the rating (2026-10-26)

Agreed with the user on its own, after a mockup: a Rating column in the table of all players,
as the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it, but on
wide screens only.

| Point | Decision |
|---|---|
| What | After Country: the rank image and the number, as the roster and the player page show a rating. The numbers are the proposal's, the same as in the roster and the matches. |
| Wide screens only | On a phone a third column cuts "Last seen" off ("online" with its dot does not wrap); the proposal fits only because its relative times wrap. Phones keep the name, the line under it, and "Last seen". |
| Joined | Stays, unlike in the proposal, which drops it for the rating (the user, 2026-10-26). |
| For the app | The website shows no rating in the list. Done on 2026-12-11: a `col-wide` Rating column after Country with `components/rating.html.twig`; the latest rated match per player in one query per page (`MatchParticipationRepository::findLatestRatingsForUsers`, the rules of `findLatestRatingForUser`), else the start rating. Checks: `MatchParticipationRepositoryTest`, `UserListPageTest::testTheRatingFollowsTheCountryOnWideScreens`. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: activity, and Joined on desktops (2026-10-26)

Agreed with the user on its own, after a mockup and seven independent players: the website's
Activity column in the table of all players, after Rating, as the team list has it.

| Point | Decision |
|---|---|
| What | Activity with two decimals, the team list's number for a player (match minutes of the last 45 days, divided by 15). On wide screens the intro explains it with the team list's sentence. |
| Tablets and desktops | Seven columns need about 1100 px. From 75em both Activity and Joined show; below, on tablets, Activity instead of Joined; phones show neither. The user's idea. |
| Players | All seven (captain, member of a paused team, new player, admin, veteran, one with low colour vision, one with a screen reader) chose Activity instead of Joined on tablets and both on desktops: Activity shows who really plays, Joined rarely changes what they do, and the player page has it. |
| Room and font | Six of six sighted players read "6.00 Mar 2019" as one value, so Activity keeps room before Joined. Six found the Activity header in another font (the numbers' mono); it is now set like the other headers. |
| The sentence | Five took a bare "6.00" next to the rating for a second score and skip the intro; the screen reader user wanted the sentence right before the table. It stays in the intro, as in the team list (the user, 2026-10-26). |
| Later | Six want to sort by Activity. Also named: two decimals look falsely exact; a paused team's "0.00" reads as "gone"; tablets lose a mark for new players; the rank images need explaining. |
| For the app | The website shows Activity as its last column, and Joined and Last Login on every width. Done on 2026-12-11: Activity and Joined are `col-wide` (desktops only), Joined on one line; the columns stand as in the reference (Name, Team, Country, Rating, Activity, Joined, Last seen). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_players.mjs` |

## Team names up to 50 characters (2026-10-26)

Agreed with the user on its own, while the app got its team name check: a team name has up to
50 characters, not 30.

| Point | Decision |
|---|---|
| What | Team edit: `maxlength` 50 and the hint "Up to 50 characters. It appears in the table and in every result."; the specimen's example field and the rule for the Leave button say 50 too. |
| Why | The app allowed 100. Five independent players (captain, new player, admin, veteran, screen reader user) found 100 too long; four suggested 40, the screen reader user 50. The user chose 50. |
| Found while checking | At 320 px a long hyphenated word ("Pfannerstill-Hackett-Schneider") sticks out of the home page's results table by 7 px, because a team name never breaks at its own hyphen (`team_name()`). It happens at 30 characters already; 50 make longer words possible. A point of its own. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: last seen, a time for everyone (2026-10-26)

Agreed with the user on its own, after seven independent players: the last column of the table
of all players stays "Last seen" and shows a time for every player, as the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal draws it.

| Point | Decision |
|---|---|
| What | "2 min ago", "3 h ago", "yesterday", the viewer's own row "just now", in a `<time>` with the moment. No green "online" in the table: the box "Online now" above says who is here now. |
| Data | When the player's browser last had the site open: the presence heartbeat the app keeps per player (`UserPresenceEntity::lastSeenAt`), the same that fills "Online now". |
| Players | Seven players (captain, member of a paused team, new player, admin, veteran, one with low colour vision, one with a screen reader) rated five options (1 to 5): "Last seen" with "online" 2.7, "Last seen" as a time 3.3, "Last activity" 1.6, "Last login" 1.0, "Last match" 4.3. Five picked "Last match", the admin and the paused member "Last seen" as a time; the user chose "Last seen". |
| What they read | "Last activity" next to Activity reads as the last match for all seven. "Last seen" leaves open where; three think of the game servers first. "online" sounds like "in the game" and repeats the box. "Last login" goes stale for players who stay logged in. |
| Their ideas | A small green dot by the name for those in "Online now"; "Last match" in a tooltip or on the player page; "Last seen" as the latest of website and game server, with the time and place in a tooltip. |
| For the app | The website shows "Last Login", the forum login's date ("Never" for many). Done on 2026-12-11: the last column "Last seen" shows the later of the heartbeat (`UserPresenceRepository::lastSeenByUser`) and the last login, as `time_tag(…, 'ago')`. The server writes it by the UTC calendar (`DateTimeFormatter::ago`), the browser again from now in the viewer's zone (`local_time.js`, same rules), so a cached page stays right; the tooltip keeps the UTC moment. After a week it shows the day; a player never seen reads "Never". Long callsigns may break in the name cell, so the table fits at 320 px. Checks: `DateTimeFormatterTest`, `UserListPageTest`, `tests/e2e/local_time.spec.ts` (Berlin: across midnight, yesterday, a week). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Players: "Online now", each player once (2026-10-26)

Agreed with the user on its own, after three rounds of seven independent players: the box
"Online now" above the player table, neither Daylight's old box nor the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's, but the form the players
drew themselves.

| Point | Decision |
|---|---|
| What | Each player once. The game servers first: name, "3 playing", the address, the players there as cards, each saying "also on this website" or "not on this website". A server without players is one line ("Owl CTF 2 … nobody playing"). Then "Only on this website" with the rest. The team, or "no team", on every width. Below: "Updated 1 min ago · Server Tracker". `#servers` (menu, footer) leads to the box. |
| Not taken | The proposal's summary sentence ("9 online: 8 …, 3 of them on both"), its "Message" link per player, its second full list of the website, and its long footnote; Daylight's two columns with only a count per server. |
| Round 1 | Names per server: Daylight's box with names versus the proposal's. Desktop 4 to 3, phone 5 to 2 for Daylight's; five proposed the same third form on their own. All seven need the server address to join; six found the summary sentence arithmetic; five found the "Message" links noise. |
| Round 2 | The third form without the website note lost whether a server player can be written to (the user's catch); four had named it helpful. The note came back as words, not colour. |
| Round 3 | All seven rated the third form 4 of 5, the best of the three. |
| Words, not colour | The user asked whether a coloured mark could replace the words. Seven players saw C (words), D (an orange card) and E (the green "online" dot before the name, the words hidden for screen readers): C 4.0, D 1.0, E 2.4; six picked C. None read D's orange as "on the website": orange means "you / your team" here, the player with low colour vision barely sees it, a screen reader gets nothing. E's dot read as "online" or "playing", in a box that already says "Online now". Words stay (the user, 2026-10-26). |
| Names as links | Six players did not see that the cards lead anywhere. Only the name is the link now, blue and underlined as in the table; team and note are text, so a screen reader hears just the name (the screen reader user's wish). The whole card stays the target: the link stretches over it, since the name alone would be about 22 px tall (the user, 2026-10-26). |
| The note | Seven players rated four ways to write it (1 to 5): both notes as built 4.1, only "not on this website" 3.6, only "only in the game" 3.9, only "also on this website" 2.7. Each of the first three was picked twice, the last by the screen reader user (whom can I write to). With both notes nothing rests on a missing line, which five read as missing data. The note stays as built: the highest approval (the user, 2026-10-26). |
| You and Your team | The viewer's card says "You" (instead of the team), teammates' cards "Your team" after the team, as the table and the match list mark them. Four players wanted it to find their team; the admin, the veteran and the new player found it noise, but it shows only where it applies. In the app the browser adds both, so the page stays the same for every viewer (the user, 2026-10-26). |
| Address | Stays plain text, without a "Copy" button, though three players asked to copy it with one tap (the user, 2026-10-26). |
| Later | Ideas from single players: the players' pictures instead of initials, "match running" on a league server, "9 online" next to the heading, two short cards per row on phones. |
| Data | Who plays on which server (`SERVERS_ONLINE` in the demo data). The website today gets only a count per server; the names are new data from the game servers. |
| For the app | In the app since 2026-12-11: the tracker keeps each server's callsigns, and the fragment of "Online now" shows the servers, their players ("also on this website", "not on this website", "no league account"), "Only on this website", and "Updated … · Server Tracker". Only for viewers who may open the server tracker (`SERVER_VIEW`); visitors see the players on this website only (the user, 2026-12-11). "You" and "Your team" since 2026-12-11 (`online_marks_controller.js`, from `data-viewer-id` and `data-viewer-team-id` on the account in the header). The cards say the team alone, without how long ago a player was active (since 2026-12-11). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_players.mjs` |

## Errors at the field (2026-10-26)

Agreed with the user point by point, after a screen reader player reported that the website's
form errors are not tied to their fields, and after three independent reviews (Symfony,
frontend, the screen reader player). New rule in `docs/design/daylight.md`: "Errors at the field".

| Point | Decision |
|---|---|
| Order | The error right below its field, the hint below the error; the field points to the error, then the hint (`aria-describedby`), so a screen reader reads them in the order shown. The user asked for common practice: sources agree on tying the error to the field, not on where it stands, so the order of `team-edit-error` stays. |
| Groups | Fields made of several controls (radio buttons, a duration, the teams of a match) are a `fieldset` named by its `legend`, without a frame. The group points to its error and hint; its own controls carry `aria-invalid`, since screen readers seldom say "invalid" for a group. The group's error stands at its end, as below a field (not after the legend as some design systems do: those put every error above its field). |
| Focus | After a refused save, the first field with an error has the focus, so a screen reader says at once that saving failed. The summary on top (`team-edit-error`) stays a task of its own. Changed on 2026-12-10: the summary has the focus (see "Team edit with an error"). |
| Specimen | "Score" shows its error and then a hint, the "Team name" hint is tied to its field, and a new group "Type" shows an error at its end. |
| For the app | Before, the website wrote errors as a list after the hint, not tied to the field, and groups were a `div` with an unattached label. In Dark the error border fell back to a red with 2.85:1 on the card; the user chose Dark's error text red `#f87171` (4.98:1). Done in the app on 2026-10-26, with the focus and the picker. |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Messages: the sender's picture (2026-10-26)

Agreed with the user on its own, after a mockup: the message list (`messages`) shows the
sender's picture, as the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal
draws it.

| Point | Decision |
|---|---|
| What | The picture in the round avatar where the sender has one, else the initial, as in the player list. In the demo data Løkke and candido.herzog have pictures. |
| Unread count | The plain "2" on the Inbox tab stays, as today. Seven players rated it 4.6 against the proposal's sentence "2 of 4 messages unread." (3.0) and the user's idea of a popup on the "2" for the mouse (2.4: nobody hovers over a number they know; phones have no hover). A second round on "2 new" in the badge: "2" 4.4, "2 new" 3.7, picked only by the two who suggested it; against it the numbers' type, four orange "new" close together, the header's plain "2", and for the screen reader "new" on the tab but "Unread:" on each message (the user, 2026-10-26). |
| Contacts box | Not taken: the proposal's box "Online among your contacts" beside the list (who of the inbox is online, where, with "Message" links). "Online now" on the player list already shows who is around (the user, 2026-10-26). |
| For the app | Done on 2026-11-12: `templates/components/avatar.html.twig` (picture with empty alt text, else the initial) in `templates/pages/message/_list_item.html.twig`, round 36 px from `assets/styles/components/_avatar.scss`, sky disc in Daylight; the Sent folder shows the sender as its "From" line does. Checked by `tests/Application/MessageListPageTest.php` and `tests/e2e/messages.spec.ts` (320 and 1280 px). |
| Agreed | By the user on 2026-10-26. |
| Checks | `design/_tools/test_pages.py` |

## Match page: result, players, entry (2026-10-27)

Agreed with the user on its own, after seven independent players: the match page (`match`, and
the referee's and the admin's views) takes the head, the result, the players and the entry line
of the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal.

| Point | Decision |
|---|---|
| What | Head: type, time, length and the server ("Owl CTF"). "Result": one row per team by place (place, team and colour, score, the rating's change and "1246 → 1260"), the same for any number of teams; then "Rating moved 14 points for a full 30-minute match: what one team wins, the other loses." "Players": one box per team. Below: "Entered … by … · last edited … by …". The two-sided scoreboard and the facts box are gone. |
| Players | Seven players saw Daylight's page (X) and the proposal's (Y) blind: Y 4.3 on desktops and 4.1 on phones, X 2.9 and 2.0; all seven picked Y. For Y: any number of teams, rating before and after in one row, the server, who entered and who edited. Against X: room for two teams only, giant numbers on phones, the mirrored right side (number before name), the facts box repeating the head. |
| Below the match | "Other matches between Treutel-Olson and Leffler-Stark": the other matches of the match's teams (with any further teams), by date played, in the match list's table. Seven players rated three ways (1 to 5): Daylight's "Recent matches" 2.1, the proposal's "Latest results" 2.0, these matches 4.4; all seven picked them. Five found the first heading "Their other matches" unclear; the screen reader user hears a heading alone, so it names both teams and needs no extra line (the user, 2026-10-27). |
| No "Winner" tag | The place alone names the winner: "1st", no orange "Winner" tag. Nine people (the seven players, a referee who enters results, another admin of the league) rated "1st" and "Winner" 3.0 and "1st" only 4.3, all picking it: the headline and "1st" already say it, and in a draw ("=1st") the tag raises who gets it (the user, 2026-10-27). |
| Plain score | The winner's score stays plain, not on the orange tile of the match lists. The same nine split 4 to 4 (the screen reader user without preference); plain 3.9, tile 3.6. Against the tile: the headline and "1st" already name the winner, the tile pushes the scores out of line, and orange also means "Your team" (the user, 2026-10-27). |
| Winner's bar | The winner's row carries the tangerine bar at its start, the user's choice for an orange accent (2026-10-27). Decoration only: it adds no word, so screen readers get nothing of it; "1st" says it. The same nine had preferred no mark (4.4 against 1.3 for this bar and 2.1 for a short notch): elsewhere this bar means "you / your team", so some read the winner as their own team; the screen reader user warned a teammate might say "we're the orange row" after a loss. Three would rather have had the orange score tile. |
| Next | Asked one at a time: links to each team's matches (left out for now: every team name already leads to its page) and a tally; "not rated" on every player of a three-team match (three); small pale rating numbers (two); the date line before the heading for screen readers. |
| For the app | In the app since 2026-12-11: "Result" as one row per team by place ("1st", "shared" under a shared place, team and colour, score, the change and "1200 → 1225"), the winner's bar (`--winner-bar`, tangerine in Daylight), the header row from 48em, and "Rating moved … for a full …-minute match" under it; three teams and more say "Not rated: …" once ("Match page: three teams"). Ratings show only where every team has them: fun matches and old matches without the numbers show none and no note. "Players" as one box per team with the sentences of "Match page: players not recorded", and in a rated match each player's rating after it and the change (`MatchParticipationEntity`, `ParticipantViewData::ratingChange()`). The entry line is one sentence, "Entered … by … · last edited … by …". Below the match, "Other matches between A and B" (with three teams or more "… between two of these teams"): the newest 10 other matches in which at least two of its teams played, in the match list's table (`MatchRepository::findOtherMatchesBetween()`, `MatchService::OTHER_MATCHES`); without any, the section is left out (the reference draws an empty table on `match-big-numbers`). The "Draw / Scores level" box and the "Results" table are gone. Checks: `MatchShowPageTest`, `tests/e2e/match_show.spec.ts`. Before: the website shows a "Draw / Scores level" box with the big score and a "Results" table with a Players column, and "Entered by … · …". |
| Agreed | By the user on 2026-10-27. |
| Server | Stays in the reference and comes to the app later, as its own task (the user, 2026-12-15): a match does not record its server yet. That needs a column (a migration), the server that reports a match filling it in, and a choice in the form for matches entered by hand. Until then the app's head has no server. |
| Length | "30 min" in the head, as drawn; the app wrote "30 minutes" until 2026-12-15 (the user chose the reference's). The form's choices keep "30 minutes". |
| Checks | `design/_tools/test_pages.py` |

## Match page: three teams (2026-10-27)

Agreed with the user on its own, after nine independent players and admins: a match of three
teams (`match-3`) uses the match page, not the old scoreboard for three teams and not the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's page.

| Point | Decision |
|---|---|
| What | Head: type, "3 teams", time, length, server. "Result": one row per team by place, no rating column; the winner's bar as on `match`. Under it, said once: "Not rated: the league rates matches between two teams only. It decides later how matches with 3 teams count." "Players": the names per team, without ratings. Entry line: "Entered … by …" (never edited, so no "last edited"). |
| Players | Nine people (the seven players, a referee, another admin of the league) saw the proposal's page (K) and this one (M) blind: M 4.0, K 2.3; all nine picked M. For M: "not rated" once with its reason, calm player lists, the matches of these teams below. Against K: "not rated" seven times beside the players, three orange marks in the first row (bar, "Winner", "Your team") that wrap on phones, and the league's latest results below. |
| Below the match | "Other matches between two of these teams": the matches between any two of the teams, by date played, in the match list's table. All nine read the mockup's "Other matches between Treutel-Olson, Corwin Ltd and Leffler-Stark" as matches of all three together, and on phones it took three lines; four proposed "two of these teams". With two teams the heading names both, as before (the user, 2026-10-27). |
| Match list | Match #21 in the match list leads to `match-3`. |
| Not taken | The old page for three teams: the "Not rated yet" alert, the scoreboard with "Winner" and "2nd place", the facts box, and "Recent matches" of the whole league below. |
| Noted | Seven of the nine object again to the winner's bar (elsewhere it means "you / your team"); the bar stays, the user's choice. Three want "You" and "Your team" on the page when logged in (in the app the browser would add them). The referee noted the table below is built differently from the result above ("#", "Rating after", the rank picture). |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_match.mjs` |

## Old match page styles removed (2026-10-27)

Agreed with the user on its own: the styles of the old match pages go, since no page uses them
since the match page and `match-3` show the result by place.

| Point | Decision |
|---|---|
| What | Removed from `base.css` and `system.css`: the scoreboard, the two sides with their "Winner" label and big score, the facts box, and the ranked result rows of the old three-team page. |
| Specimen | The "Score" sample under Typography now shows the match page's score (`standing__num`), not the old big score. |
| Result list | Also gone: the result list for two teams (one line per match, "5 : 3", the winner's score on an orange tile), with its code (`result_row`) and demo data (`RESULTS`). Its last page was the old three-team page's "Recent matches"; match lists now use the match list's table everywhere. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Match headline from four teams on (2026-10-27)

Agreed with the user on its own, after two rounds of nine independent players and admins: from
four teams on, the match headline names the winner, the score against the runner-up and how many
others played, as the players proposed themselves. It comes from the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's `match-6`, whose other
points are asked one at a time.

| Point | Decision |
|---|---|
| What | "Treutel-Olson won 9–7 ahead of Leffler-Stark and 4 other teams". Two teams keep "Treutel-Olson beat Leffler-Stark 5–3", three teams "Treutel-Olson won ahead of Corwin Ltd and Leffler-Stark (6–4–1)". |
| Round 1 | Every team in the headline (E, as built) 1.0 against the proposal's "won among 6 teams, 2 points ahead of …" (F) 4.1; all nine picked F. Team names with commas and "and" ran together in E ("Abbott, Dach and Marquardt and Kub-Rempel"); the new player miscounted; on phones it took eight lines and broke inside the score. Eight wanted the score instead of "2 points", which the new player read as rating points; six wrote the form taken here. |
| Round 2 | "6-team match" (G) 2.1 and the players' own form (H) 4.9; all nine picked H. G only repeats the "6 teams" tag and is the one headline that does not say who won; in a screen reader's list of headings every big match sounds alike. H reads like "beat … 5–3" and stays three lines on phones. |
| Shared places | A team is named where it holds its place alone, or where two share the win; otherwise the teams are counted. "Treutel-Olson won 9–7 ahead of 5 other teams" (2nd shared); "Treutel-Olson and Leffler-Stark shared the win 9–9 ahead of 4 other teams"; "5 teams shared the win 3–0 ahead of Kub-Rempel" (the user's case: five level, one behind; several behind: "3 teams shared the win 5–2 ahead of 3 other teams"); "All 6 teams drew, 3 each". |
| Round 3 | Three cases, each with three ways (1 to 5), all nine picking the same in each. Two share 1st: every score 2.9, names and "9–9 ahead of 4 other teams" 4.8, "6-team match" 2.0. Two share 2nd: one runner-up named 2.0 (it suggests that team was second alone), both named 1.6 (the screen reader user counted four teams), counted 4.7. Five share 1st: five names 1.0, counted 4.4, "6-team match" 2.1; four asked for the score where H has it ("3–0 ahead of"). The veteran and the player with low colour vision would count two winners too, since two names with "and" blur as well (the user, 2026-10-27). |
| Score | The score never breaks across lines ("9–" and "7" on a desktop, six of nine), in every headline, two and three teams included. |
| For the app | In the app since 2026-12-11: the match page's headline and title are the sentence for every number of teams (`App\Service\MatchHeadline`, Twig `match_headline()`), names and score in `.nobr`, balanced lines at most 22ch wide; a match with a lone result keeps "Match #n". The head's line reads type, "n teams" from three on, time, length. Checks: `tests/Service/MatchHeadlineTest.php` (the reference's cases), `MatchShowPageTest`. Before: the website writes no result sentence yet; `MatchRanking` already orders the teams by place. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Match result: shared places (2026-10-27)

Agreed with the user on its own, after two rounds of nine independent players and admins: in
the result of a match page a shared place says "shared" under it, and every team on 1st carries
the winner's bar. From the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's
`match-6`, which writes "=4th".

| Point | Decision |
|---|---|
| What | "2nd" and a small "shared" under it, for everyone, in muted ink (7.4:1 on white, AAA; the user asked for it to read well). A place held alone says nothing more. A draw reads "1st shared" twice. The next place after a shared one is skipped, as before (two at 2nd, then 4th). |
| Winner's bar | Every team on 1st carries it, also when they share the win; when every team is level nobody won and no row carries it (the user, 2026-10-27; the level case is the reference's guess). |
| Round 1 | "2nd" twice (J) 3.9 against "=2nd" (L) 3.3; six picked J, three L. For L: two "2nd" rows and the missing 3rd look like a typo or a data error, and players would ask the admins. Against L: "=" is a British sports habit many do not know, the screen reader reads "equals 2nd", in small type the player with low colour vision saw a minus. The screen reader user proposed a hidden ", shared"; the new player and the veteran a visible "2nd (tie)" or "2nd (shared)". |
| Round 2 | J with the hidden word 3.6, L 2.9, a visible "shared" under the place (N) 4.8; all nine picked N: one plain word answers "is this a mistake?", nobody decodes a symbol, and sighted and screen reader users get the same word. Three found it small and pale on desktops; the other league admin would put it on one line there. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Match result: a team without a colour (2026-10-27)

Agreed with the user on its own, after nine independent players and admins: in the result of a
match page a team without a recorded colour shows only its name. Not the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "no colour recorded".

| Point | Decision |
|---|---|
| What | No circle, no words, no dash: only the team name. Teams with a colour keep the circle and its name. The colour comes from the game server's report; a referee entering a match by hand may leave it out for one, several or all teams. |
| Players | Four ways, each with one team and with no team without a colour (1 to 5): an empty circle (as built) 2.2, "no colour recorded" 3.1, nothing 4.3, "—" (the website today) 2.3; all nine picked nothing. The empty circle read as white, observer or a picture that did not load; the player with low colour vision barely saw it. "no colour recorded" was clear for one team but six times when no team had one, like the dropped "not rated" beside every player. The dash looked like a missing score (alone on a line on phones) and a screen reader read it into the score. The colour is a side detail of a past match; the league admin sees a missing one in the edit form. |
| For the app | In the app since 2026-12-11 (`MatchShowPageTest::testFourTeamsShowSharedPlacesAndATeamWithoutColour`). Before: the website shows "—" in its results table. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Match page: players not recorded (2026-10-27)

Agreed with the user on its own, after nine independent players and admins: when players were
not recorded for a match, the Players section says so in one sentence instead of empty boxes.
From the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's `match-6`, worded
with "Players" (the new player's wish, the user, 2026-10-27).

| Point | Decision |
|---|---|
| What | No team recorded: "Players were not recorded for this match." Some teams recorded: their boxes, then "Players were not recorded for the other 4 teams." ("the other team" for one). In a rated match the sentence adds "Recording them is optional; without them, player ratings stay as they were." The proposal's "They are optional" became "Recording them is optional", since "they" would now mean the players (the user, 2026-10-27). |
| Players | Three cases, four ways each (1 to 5): empty boxes per team (as built) 1.1, 1.0 and 1.2; one sentence 5.0, 5.0 and 4.4; leaving the section or the missing teams out 2.7, 1.8 and 2.2; a box per team saying "not recorded" 2.9, 3.0 and 3.4. All nine picked the sentence in all three cases. Empty boxes look broken or still loading, and a screen reader hits team headings with nothing under them. Leaving out hides why a player's rating did not move, and missing teams look forgotten or deleted; for the colour, leaving out was right, but players matter more. Six "not recorded" boxes repeat like the dropped "not rated" beside every player. Three asked to drop the rating clause where nothing is rated. |
| Later | The captain's idea: tell players how to get them added ("a captain can ask the referee"). |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Match page: six teams (2026-10-27)

Agreed with the user on its own: the [`daylight-data-2`](../proposals/daylight-data-2/README.md)
proposal's `match-6` becomes `match-6`, the match page with six teams, built with the decisions
above (headline from four teams on, shared places, a team without a colour, players not
recorded).

| Point | Decision |
|---|---|
| What | The proposal's six teams and scores (9–7–5–3–3–0): Corwin Ltd and Abbott, Dach and Marquardt share 4th, Kub-Rempel has no colour, no players were recorded. Headline "Treutel-Olson won 9–7 ahead of Leffler-Stark and 4 other teams"; "Not rated" once; "Players were not recorded for this match."; entered and last edited by the referee; below, "Other matches between two of these teams". |
| Not taken | The proposal's match title "Summer cup final" (the app has no title for a match), its "Winner" tag and "=4th", and its latest results of the whole league below. |
| Number | Match #8 with the proposal's date (Sun, 30 Aug 2026): older than the first page of the match list. The demo data's numbers already differ between the team history and the match list. |
| Later | The match list still shows a shared place as the same number twice ("1, 1" in a draw), without "shared"; whether lists take the match page's "shared" is open. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_match.mjs` |

## Match page: a match entered late (2026-10-27)

Agreed with the user on its own, after nine independent players and admins: a match entered
more than 7 days after it was played says so on its page, in two places, worded as facts. From
the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's `match-late`; the
demo page is `match-late` (the team history's late #6).

| Point | Decision |
|---|---|
| What | Under the headline, the lists' tag "Entered 12 days after the match". Above the entry line, a note with the same title: "Ratings are counted in the order matches were played, so entering it on 21 Aug changed the ratings of Treutel-Olson and Kub-Rempel in every match they played since 9 Aug. Questions? Write to nth_degree." A match that is not rated has only the question. Warning colours, as the lists tint a late row. |
| Players | Four ways (1 to 5): nothing (as built) 1.9, the proposal's note under the headline 3.1, only the tag in the head 3.2, the note at the foot 4.1; eight of nine wanted the tag at the top and the note at the foot together. The note under the headline pushes the result a screen down on phones; the tag alone does not say what changed; nothing leaves players asking the admins why later ratings moved. The screen reader user skips a tag before the headline, so it follows it. |
| Wording | Seven found the proposal's note pointing at the person: it opened with the name, in a warning box, and ended "if something about it looks wrong". The note now opens with the effect, names the person only in the link (the entry line names them anyway), and asks "Questions?" (the user, 2026-10-27). |
| Fixed | "Other matches between Treutel-Olson and …" broke inside a team name on phones; the names now keep their hyphen, and the title's text is one piece in its flex box. |
| For the app | In the app since 2026-12-11: the tag with a clock under the headline, and the warning note above the entry line, "Questions? Write to …" linking to a new private message to the one who entered it; the ratings sentence only when the result moved ratings. Checks: `MatchShowPageTest::testALateEntrySaysWhatItChangedAndWhomToAsk`, `testALateFunMatchOnlyAsks`, `testAMatchEnteredInTimeHasNoLateNote`. Before: `MatchViewData::daysEnteredLate()` already gives the days; the match page needs the tag and the note. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_match.mjs` |

## Demo data: game server names (2026-10-27)

Agreed with the user on its own: the demo game servers no longer sound like leagues, since a
website runs one league and its servers are only places to play.

| Point | Decision |
|---|---|
| What | "League 1" → "Owl CTF", "League 2" → "Owl CTF 2", "Practice" stays: in "Online now", in every match page's head, in the team description and in two messages. The addresses (`league.bzflag.example:5154` …) stay. |
| Why | "Official · … · League 1" in a match head and "League 2 … nobody playing" read like two leagues or divisions, which the app does not support (the user, 2026-10-27). |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Players: nobody online (2026-10-27)

Agreed with the user on its own, after nine independent players and admins: the first state of
the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group. The demo
page is `players-nobody-online`, seen by a visitor (a signed-in viewer would be online).

| Point | Decision |
|---|---|
| What | "Online now" with a grey dot; on top "Nobody is online right now. The player list below shows when each player was last seen.", the link jumping to the list; for a member each server one line ("Owl CTF … nobody playing"), and the website the same: "On this website nobody signed in". The page here shows a visitor, who sees only the sentence (since 2027-01-01). |
| Players | As built (A) 2.4, with the sentence and the website as one line (B) 4.2; all nine picked B. A's lone 0 above an empty list looked broken or not loaded, to the screen reader user too. |
| Wording | The proposal's "Players who were here recently are under All players, last seen first" would be wrong here: the list is not sorted by Last seen. Eight found "All players shows …" promising that order too; the sentence now only points at the list. Seven asked for the grey dot. |
| Only you | A signed-in player alone online is online: "Nobody else is online right now. …", their own card with "You" under "Only on this website", the dot stays green (two players asked for "Nobody else"; `players-only-you`). In the app the browser adds it, as it adds "You". |
| Nobody only on the website | When people play but nobody is only on the website, that part is one line too, "Only on this website nobody", not a 0 above an empty list. |
| Caption | The list's hidden caption said "most recently seen first", which the order does not keep; it now says "All players". The order is decided since 2026-12-12, see "Players: every column sorts". |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Home: no news yet (2026-10-27)

Agreed with the user on its own: the second state of the proposal's "Empty" group. The demo page
is `home-no-news`.

| Point | Decision |
|---|---|
| What | Before the first news, the strip keeps its heading "News" and the link, now "All news" without a count, and says "No news yet." instead of an empty list. As in the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal. |
| Agreed | By the user on 2026-10-27. |
| Checks | `design/_tools/test_pages.py` |

## Team: a new team before its first match (2026-10-28)

Agreed with the user on its own, after six of nine independent players and admins (three hit a
usage limit): the third state of the proposal's "Empty" group. The demo page is `team-new`:
Owlbears, founded three days ago, seen by its captain.

| Point | Decision |
|---|---|
| What | Statistics: "No official two-team match yet." instead of Won 0, Drawn 0, Lost 0, Official matches 0 (wherever the record shows). Rating: "Owlbears stands at the start rating of 1200 until its first official two-team match.", without the fold that opened an empty table. |
| Players | As built 2.2, as in the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal 4.2; all six picked the proposal. Four zeros (read as "Ø" by the player with low colour vision) and an empty fold look like missing data. |
| Wording | One term, "official two-team match", in both places (a team may have played a three-team match already); "unranked" and "so nothing to count" dropped, as three players stumbled over them (the user, 2026-10-28). |
| Head | The new team's head and facts say "1200 · rank 6 of 17" and "Last match: none yet". The demo's team list leaves Owlbears out, so it counts 16. |
| Ranked from its founding | Until 2026-12-11 the head said "not ranked" and the Rating sentence "… starts at 1200 and gets a place in the standings after its first official two-team match.", against "Teams: Active and Inactive tabs", where a new team is ranked. The user chose the ranking from the founding on; the sentence lost the half that was no longer true. |
| Still as built | The pending invitations and the record against each opponent stay empty as built until their states are decided. |
| Fixed | In the facts, "1200 not ranked" (and "1260 rank 1 of 16" on every team page) sat 5 px apart: the rank picture, the rating's first item, gave the line its baseline. The number gives it now; the picture stays centred (the user, 2026-10-28). |
| For the app | In the app since 2026-12-11: the statistics (`components/team_record.html.twig`) and the Rating sentence (`pages/home/_rating_line.html.twig`), on the home page too; no fold without a rated match. The rank was so already (`docs/domain/teams.md`, "Active and inactive"). Checks: `TeamStatisticsPageTest`, `TeamRatingPageTest`. |
| Agreed | By the user on 2026-10-28. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_teams.mjs` |

## Team: recent matches before the first match (2026-10-28)

Agreed with the user on its own, after two rounds of nine independent players and admins: the
fourth state of the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's
"Empty" group, shown on `team-new`.

| Point | Decision |
|---|---|
| What | "Recent matches" stays, without a count, and says "No matches yet. A match shows up here as soon as its result is recorded." instead of the numbering line and an empty table. |
| Round 1 | As built 1.8, the proposal's sentence 4.9; all nine picked the sentence. The line on numbering and late entries above a table with only (sortable) column heads looked like a page that failed to load. Three asked who enters a match; "a referee enters it" would be wrong, as matches also come from game server reports, so "its result is recorded" covers both. |
| Round 2 | The user asked whether to leave the section out until the first match: the sentence 4.4, left out 3.0; all nine kept it. Every team page keeps the same parts; the screen reader user finds pages by their headings, and a missing one sounds like a skip or a broken page (the user, 2026-10-28). |
| Noticed | Eight of nine saw, unasked, that on phones the captain's roster cuts "Remove from team" off at the right edge (`team-captain` too). |
| For the app | In the app since 2026-12-11, on the team and the player page: no count, and the sentence. A deactivated team without a match says "No matches yet." alone, as none can show up there. Checks: `TeamRatingPageTest`, `TeamDeactivatedPageTest`, `UserShowPageTest`. |
| Agreed | By the user on 2026-10-28. |
| Checks | `design/_tools/test_pages.py` |

## Team: members are removed under Edit only (2026-10-28)

Agreed with the user on its own, after nine independent players and admins: the team page's
roster has no "Remove from team" any more; removing a member takes intent, on the team's Edit
page, and then the website's own confirmation page ("are you sure").

| Point | Decision |
|---|---|
| What | `team-edit` has a section "Members" below the form: each member with picture, country and last login, "Remove from team" for everyone but the captain (named for screen readers, "Remove vhackett from team"), and "Removing a member asks you to confirm on the next page." On phones the button sits under the name. The roster on the team page (`team-captain`, `team-admin`, `team-new`) shows members only. |
| Why | On phones the roster's last column cut "Remove from team" off at the right edge (eight of nine noticed it unasked). Nine people rated three ways: as built 1.2, the button under the name 3.7 (six picked it), a small × 3.4 (three); most asked for a check before removing, and the × read as "close" or "hide" and sat where a thumb lands. The user's aim: nobody is removed by mistake. Under Edit it has to be meant, and the confirmation page follows (the user, 2026-10-28). |
| Fixed | On `team-new` the captain had a Remove button: the check asked for the demo team's captain, not the team shown. |
| For the app | Since 2026-12-11: the team page's roster shows members only (no Remove column, and the actions frame no longer says who may remove). The Edit page has "Members (n)" below the form, captain first: picture, callsign, "Ecuador · last login 3 Dec" (or "never logged in"; the app has the last login, not the last time seen), "Captain", and for everyone else whom the viewer may remove "Remove from team", named for screen readers; the note "Removing a member asks you to confirm on the next page." shows only when someone can be removed. On narrow screens the button and the Captain label go under the name. `app_team_member_remove` and its confirmation page stay; its Cancel still leads to the team page. The captain-first order is set once, in `TeamService::getViewData`; the list is a component of its own (`.people`, `.person`, components/_people.scss). Not taken from the cleanup review: "never logged in" keeps its own sentence instead of the roster's "Never"; `.form-section` now styles the Members section too, as in the reference. Checks: `TeamMemberRemovePageTest`, `TeamServiceTest`, `tests/e2e/team_create.spec.ts` (removing from Edit), `tests/e2e/team_show.spec.ts`. |
| Agreed | By the user on 2026-10-28. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_teams.mjs` |

## Team: a notice after removing a member (2026-10-28)

Agreed with the user on its own, after nine independent players and admins: after removing a
member (under Edit, then the website's "are you sure" page) the captain lands on the team page as
today, now with a notice. The demo page is `team-member-removed`.

| Point | Decision |
|---|---|
| What | Under the page head, a success notice (a status for screen readers): "vhackett was removed from Treutel-Olson. We sent vhackett a private message in your name. Removed by mistake? Invite them again.", "private message" linking to the message. The roster and the head count one member fewer. |
| Players | Back on the team page without a notice (today) 1.1, with the notice 4.1, back on Edit with the notice 4.2; seven picked Edit (several removals in a row), two the team page (on Edit they wondered whether Save was still needed). The user chose the team page (2026-10-28). |
| Wording | The website writes the message to the removed player in the remover's name ("You were removed from …"); six stumbled over "from you" and "they got", as they did not write it and it is not read yet. The notice says "in your name", repeats the name (the screen reader user), links the message (four asked) and names the way back (two). |
| For the app | Done on 2026-11-14: the redirect carries `?removed=<id>`, the frame `member-removed` (`role="status"`) loads `TeamController::memberRemovedNotice` (private, 15 minutes, from the website's message), `templates/pages/team/_member_removed_notice.html.twig`. Checked by `tests/Application/TeamMemberRemovedNoticeTest.php` and `tests/e2e/team_create.spec.ts`. |
| Agreed | By the user on 2026-10-28, the place and the wording. |
| Checks | `design/_tools/test_pages.py` |

## Teams: no inactive teams (2026-10-28)

Agreed with the user on its own, after nine independent players and admins: the fifth state of
the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group. The demo
page is `teams-inactive-none`.

| Point | Decision |
|---|---|
| What | The Inactive tab stays, with its 0, and says "No inactive teams: every team played a match in the last 45 days. A team that goes 45 days without one shows up here." instead of the tab's explanation, an empty table and the rank legend. |
| Deactivated | The link "Deactivated teams (n)" shows only when a team is deactivated; at 0 it led to an empty page (three asked; the user, 2026-10-28). |
| Players | As built 2.0, the proposal's sentence 4.3; all nine picked the sentence. The empty table and a legend for rank images that are not there looked broken. The wording follows them: "No inactive teams" ties it to the tab, "a match" says that visiting the site does not count, and four asked for the rule. |
| Later | The new player could not tell "Inactive" from "Deactivated". |
| For the app | Since 2026-12-10, with the tabs: the empty Inactive tab says the sentence instead of a table (`TeamListTabsPageTest`). The "Deactivated teams (n)" link since 2026-12-11, with its own list. |
| Agreed | By the user on 2026-10-28. |
| Checks | `design/_tools/test_pages.py` |

## Team: no description, no hint (2026-10-28)

Agreed with the user on its own: the sixth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group. A team
without a description shows nothing in its place, to anyone, the captain included (as built;
see `team-new`).

| Point | Decision |
|---|---|
| What | No hint such as the proposal's "No description yet. Add one: …" for the captain; the description is optional and the Edit page offers it. |
| Players | As built 2.1, the proposal's hint for the captain 4.4; all nine picked the hint (captains would not know a description exists), and seven found "how to join" at odds with "Invite only". The user decided against any hint (2026-10-28). |
| Agreed | By the user on 2026-10-28. |

## Team edit: the preview follows the typing (2026-10-28)

Agreed with the user on its own: the seventh state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group, an empty
description in the Edit page's preview (`team-edit-empty`), and with it how the preview updates.

| Point | Decision |
|---|---|
| What | No "Update preview" button: the preview follows the typing. The note says "As the team page will show it, updated as you write. Nothing is saved until you press Save." With an empty description, the preview says "Empty, so the team page shows no description." |
| Without JavaScript | No preview box: it is hidden in the HTML and a script shows it. Save shows the text on the team page. |
| Screen readers | The preview is no live region: read aloud at every pause in typing, it would cut into the typing. It is read when the reader moves to it. |
| Players | Empty box 2.0, the sentence 4.4, no box while empty 1.4; all nine picked the sentence. An empty box looked broken to all of them; without a box there was no button for the first text. Seven wanted a shorter sentence with the next step. The user then dropped the button for an update by script (2026-10-28), so the note on top names the update and the sentence stays short. |
| For the app | A Stimulus controller asks the preview route (the code that saves the text) after a pause in typing and shows the box; the reference's script only shows it. Since 2026-12-11: `description_preview_controller.js` shows the hidden box and asks `POST /teams/{id}/description-preview` (`TeamController::descriptionPreview`, only for who may edit) at once and 400 ms after each pause in typing; the route renders with `TeamDescriptionRenderer`, which saving now uses too, so the preview shows what saving keeps. "Preview", the note, the text with the team page's description styles, or "Empty, so the team page shows no description."; no live region. A failed load, or an answer by redirect (an expired session), empties the box and shows "Could not load the preview." with "Try again". A picture in the text is named instead of shown since the same day (see "A picture from another website in a description"). Checks: `TeamDescriptionPreviewTest`, `TeamDescriptionRendererTest`, `tests/e2e/team_edit_preview.spec.ts`. |
| Beside the text | Since 2026-12-16 in the app as in the "Team edit" decision: from 1024 px the description and its preview stand side by side, that section takes the page's width and the others keep 48rem; on phones the preview stays below. Without JavaScript the text keeps the whole section (`components/_preview.scss`). Check: `team_edit_preview.spec.ts`. |
| Agreed | By the user on 2026-10-28. |

## Team: no pending invitation (2026-10-28)

Agreed with the user on its own: the eighth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group. The
"Pending invitations" box while nobody is invited (`team-new`).

| Point | Decision |
|---|---|
| What | "No pending invitations. To invite a player without a team, open their page under Players and choose “Invite to team”." Players links to the player list. No empty list. |
| Who may not invite | An admin without a team has no "Invite to team" on player pages, so they read only "No pending invitations." |
| Not taken | The proposal's invite field in the box: a second way to invite, and a bare search field shows neither who is free nor whom you pick (similar callsigns). An info button that shows the sentence on hover, focus or tap: nobody would press it, and on phones it is fiddly. |
| Players | Empty box 1.0, "No pending invitations." 3.1, the proposal's invite field 3.3, the sentence with where to invite 4.9, the info button 2.1; all nine picked the sentence. Eight wanted "without a team" in it. |
| For the app | In the app since 2026-12-10, with the sentence of 2026-11-05 ("Invitations: anyone can be invited"). Three asked for the Players link to show only players without a team; the list has no such filter (a feature of its own). |
| Agreed | By the user on 2026-10-28. |

## Player: nothing filled in yet (2026-10-28)

Agreed with the user on its own: the ninth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group. The page
of a player without a team, time zone, description, or match (`player-new`: blinkfast, seen
by another player).

| Point | Decision |
|---|---|
| What | Team "no team" in grey, as in the player list. Timezone "not set". No Description row. Statistics and Recent matches as on a new team's page. The Rating box: "No rated match yet: blinkfast stands at the start rating of 1200." |
| Players | The website's way ("(teamless)", rows without a value left out) 3.2, the proposal's way 3.8. Team: all nine for "no team" (same as the player list; "(teamless)" read like a placeholder). Time zone: eight for showing it, five of them with "not set" alone, as it tells whoever plans a match to ask; one for leaving it out. Rating box: all nine against the proposal's "the line begins with the second rated match" (which line, before any chart?). |
| Generator | `page_player` builds any player now (`player=`); before it needed a team. The rating line's own empty sentence says "the team stands at …", so a player without a rated match has the sentence above instead. |
| Later, each on its own | Seven want "Last seen" instead of "Last login" (it shows the last visit), five "Time zone" instead of "Timezone", two the "Joined" month on the page, one admin "1200 (start rating)". The captain looks for "Invite to team" here; Daylight's player page has no such button yet. |
| For the app | The website writes "(teamless)" and leaves the time zone row out when it is not set. Done in part on 2026-12-11: Team "no team" in grey (not a link), the row "Time zone" always, "not set" in grey (`templates/pages/user/show.html.twig`). The Rating row, Statistics ("No official two-team match yet.") and the Rating box with its empty sentence came the same day, with the other parts of the page. Check: `UserShowPageTest`. |
| Agreed | By the user on 2026-10-28. |

## Messages: nothing unread (2026-10-29)

Agreed with the user on its own: the tenth and last state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Empty" group. The inbox
when every message is read (`messages-all-read`).

| Point | Decision |
|---|---|
| What | No number at the envelope in the header (screen readers hear "Messages") and none on the Inbox tab; no sentence above the list. From one unread message on, both show the number as before. |
| Not taken | An orange "0" (a false alarm on every page) and the proposal's "0 of 4 messages unread." above the list (it says what the list already shows). |
| Players | Badge with 0: 1.1, the proposal's sentence 2.7, no number anywhere 4.9; all nine picked no number, as mail and chat apps do. |
| Generator | The header and the Inbox tab count the unread messages of the inbox; before, both said 2 on every page. |
| For the app | The website's Inbox badge already shows only from one unread message on; the header envelope since 2026-11-12 too (see "Header unread count: loaded and refreshed"). |
| Agreed | By the user on 2026-10-29. |

## Player page: last seen, time zone, joined, invite (2026-10-29)

Agreed with the user point by point: the follow-ups the nine players and admins raised on the
page of a player with nothing filled in (`player-new`), and a page that asks before an
invitation goes out (`player-invite`).

| Point | Decision |
|---|---|
| Last seen | The player page, the team roster and the members list under Edit say "Last seen" with the player list's value, the last visit, not the last sign-in. One fact, one word: the roster's "2 h ago" for candido.herzog no longer contradicts the list's "2 min ago". Seven of nine asked for it. |
| Time zone | "Time zone", two words, as the profile form already writes it; five asked. |
| Joined | The month the player joined, as in the player list, as a row after "Last seen"; on phones the list does not show it. Two asked. |
| Invite to team | On the page of a player without a team, for a viewer who may invite: "Invite to team" after "Send message" (the main action stays messaging), leading to a page that asks first, as removing a member does. The user's choice. |
| The page that asks | "Invite blinkfast to Leffler-Stark?", then What happens: "blinkfast gets a private message from you and can accept or decline." "If blinkfast accepts, they join Leffler-Stark right away." "The invitation expires after 7 days, on Sun 4 Oct." "Until blinkfast answers or it expires, your team sees it under Pending invitations, with your name. Only the captain or an admin can revoke it." Then "Send invitation" (primary, not red: nothing is lost) and "Cancel" back to the player. |
| Players | All nine rated the page 4 of 5. All nine wanted the message to say it comes from the inviter, and "Until then" made precise (until the answer or the expiry, and that a member cannot take it back). Lines 2 and 3 kept by all, the date welcomed. |
| Later, each on its own | An optional personal note with the invitation (four asked). Other open invitations when the player joins a team (two). A notice on the player page after sending (one). |
| For the app | "Invite to Team" sends at once today: it needs the page that asks (GET) with the form, and a private message from the inviter instead of the e-mail placeholder. Members may revoke today (Daylight: the captain and admins). The roster shows the last sign-in (`lastLoginAt`); the player list's last seen comes from presence. Done in part on 2026-12-11: the player page, the roster and the members list under Edit say "Last seen" with the player list's value (`UserPresenceRepository::lastSeen`: the later of heartbeat and login, `time_tag(…, 'ago')`; `TeamMemberViewData::$lastLoginAt` → `$lastSeenAt`, `team.label.last_login_on` → `team.label.last_seen_ago`); "Time zone" in two words, always shown; "Joined" as a month after "Last seen"; the facts' labels without a colon, and a long value breaks in its row at 320 px. Revoking: only the captain or an admin since 2026-12-11 (`TeamInvitationVoter`, the Revoke button asks it per invitation). The page that asks since 2026-12-11: "Invite to team" is a secondary link after "Send message" (an admin's "Edit" stays first, as `player-admin`), to `GET /users/{id}/invite` (`UserController::inviteAsk`, the same rule as the link, else 403) with the four lines (the second for a player on a team as in `player-invite-on-team`; the expiry from `TeamInvitationEntity::VALID_DAYS`), "Send invitation" and Cancel; the private message from the inviter was already sent (`TeamInvitationNotificationSubscriber`). The note followed the same day (next section). Checks: `UserShowPageTest`, `TeamMemberRemovePageTest`, `TeamServiceTest`, `TeamInvitationVoterTest`, `TeamInvitationsFragmentTest::testOnlyTheCaptainSeesRevoke`, `PlayerInvitationNoticeTest`, `tests/e2e/team_create.spec.ts`, `busy_button.spec.ts`, `player_invitation_notice.spec.ts`. |
| Expiry day | Since 2026-12-16 the page that asks says "on Sun 4 Oct" as drawn, with the new date style `day` (`DateStyleEnum::DAY`, `local_time.js`: the weekday, the day, the month, the year only when it is not this year); before, "on 4 Oct". Check: `TeamInvitationActionPageTest`, `local_time.spec.ts`. |
| Agreed | By the user on 2026-10-29. |

## Invitations: a note, ended invitations, a notice after sending (2026-10-29)

Agreed with the user point by point, each after the nine players and admins weighed in: the
follow-ups to the page that asks before an invitation goes out.

| Point | Decision |
|---|---|
| A note | `player-invite` takes an optional "Note to blinkfast", up to 500 characters, sent in the same private message. The field starts empty; the hint gives the example: "Sent with the invitation, for example when your team plays. Up to 500 characters." No preview: messages are plain text, so what you type is what blinkfast gets. Players: no note 2.7, the note 4.9, the note with a live preview 3.0; all nine picked the note (the preview repeats the note and pushes "Send invitation" down on phones). |
| Other open invitations | When the player joins a team, every other open invitation ends at once and leaves that team's Pending invitations. The invite page's last line says "Until blinkfast answers, joins another team, or it expires, …". Players: ends 4.1, stays until it expires (as the website does) 1.0; all nine picked "ends". |
| Who is told | The inviter and, when someone else invited, the captain get a message from the league (`message-invitation-ended`): the owl and "Owl League" as sender, no person, no Reply, the line "An automatic message from the league; replies are not possible.", the player linked. "blinkfast joined Treutel-Olson, so your invitation to Leffler-Stark has ended." Declined ("blinkfast declined your invitation to Leffler-Stark.") and expired ("Your invitation to blinkfast for Leffler-Stark expired after 7 days without an answer. You can invite them again from their page.") the same way. The captain's copy names the inviter ("Løkke's invitation to blinkfast …"). Players: from the league 4.9, from blinkfast 1.0 (words in blinkfast's mouth), no message 2.1; all nine picked the league. Since 2026-12-12 only an expired invitation comes from the league: a declined one comes from the player who declined, so the inviter can answer them (the user; "Decline is told" below). |
| After sending | Back on the player's page (`player-invited`), a notice as after removing a member: "blinkfast was invited to Leffler-Stark. We sent blinkfast a private message from you. The invitation expires on Sun 4 Oct; until then your team sees it under Pending invitations." "Invite to team" is gone while the invitation is open. |
| Later, on its own | The message list shows "New" to the eye and "Unread:" to screen readers; one word for both (the screen reader user). |
| For the app | The note since 2026-12-11: "Note to …" (optional, 500 characters, the hint as agreed) on the page that asks; the post is trimmed and cut to 500 (`UserController::INVITATION_NOTE_MAX`), carried by `InviteUserToTeamMessage` and `TeamInvitationCreatedEvent`, and stands as typed between the facts and the link in the private message (`TeamInvitationNotificationSubscriber`). Checks: `TeamInvitationNotificationSubscriberTest::testTheNoteGoesInTheSameMessage`, `InviteUserToTeamMessageHandlerTest`, `TeamInvitationActionPageTest`, `UserShowPageTest`. The notice after sending came on 2026-11-26 ("Invitations: while the invitation is on its way"). Other open invitations stay when the player joins a team ("Invitations: anyone can be invited", 2026-11-05, replaces that point). The league's message for an expired invitation came on 2026-12-12: a message without a sender (`MessageEntity::$sender` null) shows the owl and "BZOWL", the line "An automatic message from the league; replies are not possible." and no Reply (the reply address gives 404). Message texts are plain in the app, so the player's page stands as an address under the sentence ("You can invite them again from their page:") and the names are no links; that line only goes to who can still invite. The moment comes from a delayed message made with the invitation (`TeamInvitationExpirySubscriber`, `ExpireTeamInvitationMessageHandler`), so nothing searches for expired ones. Checks: `MessageShowPageTest`, `MessageServiceTest`, `ExpireTeamInvitationDatabaseTest`, `TeamInvitationNotificationSubscriberTest`. |
| Agreed | By the user on 2026-10-29. |

## Online now: while it loads (2026-10-29)

Agreed with the user on its own: the first state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Loading" group. "Online
now" before the list arrives (`players-loading`); the page comes from the cache and is the same
for everybody, the list loads in the browser right after it.

| Point | Decision |
|---|---|
| What | The heading with a grey dot, then a small spinner and "Loading who is online…". No skeleton. The arrival of the list is not announced to screen readers (it is usually there before they reach the box, and the box refreshes). |
| The spinner | Against the proposal's "no spinner": it shows on a slow connection that something still happens. It stops on an error, so it never shows progress after loading gave up (the user). With reduced motion it is not shown at all; the line alone says it (the user). Colours from the theme (`--c-line`, `--c-blue`); the line in the muted text colour. |
| Players | Text only (the proposal) 3.9, grey bars 2.9, spinner with text 4.1; five picked the spinner, three the text, one the bars. Bars hold little room (the list is much taller) and look empty or broken to the low-vision player. The wording split four to four between "Loading" and "Checking"; the user kept "Loading", like the site's other lines. |
| Later | All nine asked what happens when the list never arrives (an error, scripts off): it must not load forever. That is the "Error" group's "Online now", and without JavaScript the "Offline"/no-script case. |
| Agreed | By the user on 2026-10-29. |

## Your team: while it loads (2026-10-29)

Agreed with the user on its own: the second state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Loading" group. "Your
team" on the home page before it arrives (`home-loading`).

| Point | Decision |
|---|---|
| What | The box stays in its place with a spinner and "Loading your team…", as "Online now" (one loading look for both). With reduced motion no spinner, only the line (the user). Its arrival is not announced. "Latest results" marks no row as "Your team" until the box has loaded. |
| Players | Spinner and text 4.4, text only (as the website) 3.6, no box until it arrives 1.1; eight picked the spinner, one the text. Without a box the page jumps: "Latest results" narrows and drops its rating columns, on phones it slides down. |
| Markup | One class for both boxes: `.loading-line` (was `.online__loading` for "Online now"). |
| Later, each on its own | A logged-in player without a team: after loading the box should say so in a sentence (seven asked); Daylight has no such state yet. Failing to load: "Error" group. On phones the loaded box is tall and pushes "Latest results" far down (two asked to hold its height or to put it below on phones). |
| Agreed | By the user on 2026-10-29. |

## Page head buttons: while they load (2026-10-29)

Agreed with the user on its own: the third state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Loading" group. The
buttons in a page head (team, player) depend on who you are, so they load after the cached page.

| Point | Decision |
|---|---|
| What | Nothing until they arrive: no loading line, no spinner, no held room. The head reads complete without them; that is how a visitor sees it (`team-visitor`). A test keeps every page head free of loading lines. |
| Why not as the boxes | The two home page boxes hold content everybody waits for; buttons are tools for a few, and most viewers of a team page are visitors who get none, so a loading line would promise something and vanish. |
| Players | Spinner and "Loading your options…" 2.6, nothing 3.9, an empty row 2.4; eight picked nothing, the screen reader user the line (to know to wait). "Options" read as vague. |
| Later | Buttons can appear under a thumb, so "Deactivate" and "Leave" must always ask first (six asked); "Deactivate" does (`team-deactivate`), Daylight's "Leave Team" leads nowhere yet. On phones the captain's "Deactivate" wraps to a second row and keeps the gap meant for the first row, so it looks indented (an admin). |
| For the app | Done (2026-11-27): the actions frame holds no loading line; "Loading…" comes only after "Try again" (see "Lazy parts: only what the page knows"). |
| Agreed | By the user on 2026-10-29. |

## Header account: before the check (2026-10-29)

Agreed with the user point by point: the fourth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Loading" group. The
account in the header before the browser knows who you are; the cached page cannot carry it.

| Point | Decision |
|---|---|
| What | The browser remembers your name from the last visit and shows it with the inbox at once (`home-account-remembered`); the unread count follows the check, about a second later (`home`). If the check finds you logged out, the corner turns to "Login" quietly. |
| Nothing remembered | "Login", as for a visitor (`team-visitor`): with nothing remembered it is almost always a visitor, and it is the same as without JavaScript. |
| Logging out | Forgets the remembered name in this browser at once, so the next person at a shared computer never sees it (all nine asked). |
| Not taken | "Login" for everybody until the check (the proposal): logged-in players read it as logged out and tap it. An empty place: never wrong, but empty on every page. A remembered unread count: a stale orange "2" sends you looking for read messages (the user, after two of the nine). Changed on 2026-12-16: the count is remembered, but the message pages correct it, so it is not stale after reading (see "Header unread count: remembered between pages"). |
| Players | "Login" until known 2.0, an empty place 3.4, remembered 4.0; seven picked remembering, two the empty place. |
| Later | On phones the account link shows only the picture letter, so it has no name for screen readers (the screen reader user; the known axe "link-name" finding). |
| For the app | Waits for the HTTP caching (the user, 2026-12-11): the app caches no page yet, so until then it would only cost a request per page and show the account later. The header is rendered per viewer today; for caching it must come from the browser: remember the name (not the count) on this device, check, and clear it on logout. The account alone does not make a page the same for everyone: also the menu entries by permission (Messages, Server Tracker), the inbox or "Login", the time zone link in the footer, and the presence heartbeat on `body` (`templates/base.html.twig`), and the content of some pages. |
| Agreed | By the user on 2026-10-29. |

## Match list: while it sorts (2026-10-29)

Agreed with the user point by point: the fifth and last state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Loading" group. A tap on
a sort heading loads the list in that order; `team-sorting` is the team page right after a tap
on "Played", before the sorted list (`team-sorted`) arrives.

| Point | Decision |
|---|---|
| What | At the tap, "Played" takes the arrow and `aria-sort`, and a small spinner sits beside the arrow. The rows stay as they are and readable until the sorted list replaces them; then the spinner goes and nothing else in the heading row moves. |
| The line above the table | Changes at the tap together with the arrow ("Most recently played first. …"), so arrow and words never disagree (seven asked; the user). For a moment it names the new order above the old rows. |
| Reduced motion | No spinner; the arrow and the line say it (the user, as for the other loading states). |
| A double tap | Two taps on the same heading within half a second count as one; a slower second tap is meant and turns the order round. The list always ends in the order of the last tap, never a late answer to an earlier one. |
| Screen readers | Every list with sort headings (team and player pages) has an empty polite status line (`role="status"`, visually hidden). Once the sorted list is in, the script writes the order into it, "Sorted: most recently played first.", so it is said once and names the order shown. Focus stays on the tapped heading. |
| Without JavaScript | The heading is a link and loads the sorted page, as before. |
| Players | The list as it is (the proposal) 2.2, dimmed with "Sorting by date played…" 3.2, a spinner in the heading 4.0; six picked the spinner, two the dimmed list, the screen reader user the proposal. Six asked for the arrow to move at once, which also gives a sign with reduced motion. Double tap: ignore taps while it sorts 3.7, every tap counts 1.3, half a second counts once 4.3; seven picked the half second, two ignoring. |
| Not taken | The dimmed list with a line: clear, but a lot for under a second, and the line pushes the table down. Ignoring taps while it sorts: the screen reader user's pick, as her "did it work?" press comes after a second of silence; she gets the arrow at once and the announcement instead. Every tap counting: a habitual double click turns the order back. |
| Later | If sorting takes more than about two seconds, say "Sorting…" once (the screen reader user). The example data hardly changes order when sorted; a late entry should visibly move (six noticed). "sort by number to see what was entered last" may read better as "Tap No. to see what was entered last." (two). Double clicks across the app, at least on deleting: a task of its own (the user). |
| For the app | In the app, on the team and the player page: `sortable_list_controller.js` with `components/sort_headings.html.twig`. Checks: `TeamMatchSortPageTest`, `tests/e2e/team_sort.spec.ts`. |
| Agreed | By the user on 2026-10-29. |

## Online now: when it could not load (2026-10-29)

Agreed with the user point by point: the first state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Error" group. "Online
now" when its list could not load (server error or timeout; `players-failed`).

| Point | Decision |
|---|---|
| What | The heading with the grey dot, then one quiet grey line, "Could not load who is online.", with a "Try again" button, and "Server Tracker" under it where the loaded box has it (without "Updated … ago"). No box, no colour, no icon. The spinner has stopped, so nothing shows progress after loading gave up (the user). |
| Try again | The line turns back into the loading line (spinner and "Loading who is online…", with reduced motion the text alone), then the list or this line again. As the button goes, focus moves to the "Online now" heading. Where the button wraps (phones) it starts at the line's edge. |
| No retry by itself | Only "Try again" loads again, so an automatic retry and a press never race (the user). |
| Screen readers | Not announced, as the arrival is not (the screen reader user); the line is read when reached. |
| Players | Red box (the proposal) 2.2, amber box 3.3, quiet line 4.1; seven picked the line, two (the captain, the colour-blind player) the amber box. Red read as "the site is broken" over a side box; red stands for errors and delete, amber for real warnings such as a late entry. All nine found "Results, tables and messages on this page still work" wrong on the players page; the user kept the first sentence alone. Four asked for the Server tracker link. |
| Not taken | A grey icon in the spinner's place, for the two who find a plain line easy to take for an empty list or to scroll past (the user kept the line plain). Retrying quietly by itself, which all nine asked for: it races with "Try again". |
| Later | The screen reader user asked to name the button "Try again to load who is online" for the list of buttons; not decided. |
| For the app | In the app since 2026-12-11: the player list carries the heading and "Loading who is online…"; the list loads from `/users/online` (`UserController::online`, the same for every viewer) into the frame `online-now` with `live_frame_controller.js`, which shows this line, "Try again" back to the loading line and focus on the heading. The dot is grey until a list of people online stands beside it. "Server Tracker" stands under the line since the same day, for viewers who see the servers in the loaded list (`SERVER_VIEW`, as the menu); not without a connection. Checks: `UserListPageTest::testOnlineNowLoadsAfterThePageOnTheFirstPageOnly`, `::testTheFailedLineLeadsToTheServerTracker`, `tests/e2e/lazy_parts.spec.ts` "Online now on the player list". Before: "Online now" is rendered with the page today, so it has no failed state yet. |
| Agreed | By the user on 2026-10-29. |

## Your team: when it could not load (2026-10-29)

Agreed with the user on its own: the second state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Error" group. "Your
team" on the home page when it could not load (`home-failed`).

| Point | Decision |
|---|---|
| What | The quiet line of "Online now": "Could not load your team." with "Try again", then the loaded box's own link, "Treutel-Olson: team page". No box, no colour, no icon; the spinner has stopped. "Latest results" marks no row as "Your team", as while it loads. |
| Without a known team | If the browser does not know your team either, the line alone: never an empty or guessed link (seven asked). |
| Try again, screen readers | As "Online now": only the button loads again, it brings back the loading line and moves focus to the heading; nothing is announced. |
| Players | The line alone 3.0, with the link 4.4, the proposal's "Your team's page has the same numbers" 3.8; five picked the link, four the proposal's sentence with the team's name. All nine wanted the same quiet look as "Online now": a louder one would alarm about your own team, and the named link is difference enough. The line alone is a dead end; the name shows the site still knows you. |
| Not taken | "Open Treutel-Olson's page" (two; five found "Treutel-Olson: team page" reads like a label): the loaded box ends with the same link, so both say the same. The proposal's sentence with the name (four). A note that "Latest results" marks no row (the colour-blind player; the screen reader user and the referee found none needed). |
| Later | The screen reader user asked to name the button "Try again to load your team", to tell it from Online now's in the list of buttons; not decided, as for "Online now". A player without a team must get the no-team sentence, never this error (three; that state is still open). |
| For the app | Done (2026-11-27) for the line alone: "Could not load your team." with "Try again" in the box (see "Lazy parts: only what the page knows"). The team page link needs the browser to know the team: with the caching. |
| Agreed | By the user on 2026-10-29. |

## Page head buttons: when they could not load (2026-10-29)

Agreed with the user point by point: the third state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Error" group. The captain's
team page when the head buttons could not load (`team-actions-failed`).

| Point | Decision |
|---|---|
| What | In the buttons' place, the quiet line of the failed boxes: "Could not load what you can do here." with "Try again". No box, no colour, no icon. Only for logged-in viewers: a visitor loads no buttons, so never sees it. |
| Why not nothing | While they load the head shows nothing ("Page head buttons: while they load"); after a failure, nothing would let a captain read a missing Edit as lost rights, and the admins would hear about it. |
| Try again, screen readers | As "Online now": only the button loads again; nothing is announced. |
| Players | Nothing 1.8, the line 4.4; all nine picked the line. All nine found "options" vague ("sounds like settings"). Then, between "what you can do here" and "your actions": 4.2 against 2.9, all nine for the first; six read "your actions" as a history of what you did. On phones "Try again" moves to a second row, which all called a small price. |
| Not taken | "Could not load your buttons." (four, two more as their second choice): the user took "what you can do here". "Your actions" (2.9). Aligning the line with the team name on phones (two): the loaded buttons start at the left edge too. |
| Later | Where focus goes after "Try again": the line goes, and while the buttons load the head shows nothing; not decided. The screen reader user asked to name the button "Try again to load what you can do"; not decided, as for the boxes. |
| For the app | Done (2026-11-27): this line in the buttons' place (see "Lazy parts: only what the page knows"). Edit and Leave keep working at their own addresses, and the server checks rights anyway (an admin). |
| Agreed | By the user on 2026-10-29. |

## Pending invitations: when they could not load (2026-10-29)

Agreed with the user on its own: the fourth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Error" group. The captain's
team page when the pending invitations could not load (`team-invitations-failed`).

| Point | Decision |
|---|---|
| What | The section keeps its heading; in its panel the quiet line of the other failed parts, "Could not load the invitations.", with "Try again". No list, no Revoke, no box, no colour, no icon. Only the button loads again; nothing is announced. |
| Why without the nine | The same pattern as "Online now", "Your team" and the head buttons; the user had it built directly. The proposal's "The rest of the page still works." went, as for "Online now". There is no other page that lists the invitations, so no link. |
| For the app | Done (2026-11-27): this line in the panel, for the viewers the actions frame says may see the invitations (see "Lazy parts: only what the page knows"). |
| Agreed | By the user on 2026-10-29. |

## Team edit preview: when it could not load (2026-10-29)

Agreed with the user point by point: the fifth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Error" group. The
description preview on "Edit team" when an update could not load (`team-edit-preview-failed`).

| Point | Decision |
|---|---|
| What | The preview keeps its heading and note; instead of the rendered text, the quiet line of the other failed parts, "Could not load the preview.", with "Try again". The text stays in its field. No box, no colour, no icon; nothing announced. |
| Honest | No reassurance the page cannot keep: the proposal's "Save still works" is not sure while something is wrong with the network (the user: honest design, no false promises). |
| Loading again | The next pause in typing loads it again, as the preview always does, and the line goes once one works; "Try again" is for after typing. Only the answer to the latest request counts, so typing and the button never race (all nine asked; the user). |
| Players | The line alone 2.6, with "Your text is not lost, and Save still works." 4.1, the last preview kept under the line 3.2; five picked the sentence, four the old preview with it. Most feared for their text when the preview went; two found the promise about Save one the page cannot keep. Against the old preview: it looks current, so Markdown gets checked against old text, and the screen reader user jumps past the line by heading. |
| Not taken | The reassurance (the user: "Save still works" is not guaranteed). The last preview kept, dimmed, under "… so it shows an earlier version" (four). "Update" for "load" (four): the preview is gone in this state, and every failed line says "load". |
| Later | The screen reader user asked to name the button "Try again to load the preview"; not decided, as for the boxes. If Save itself fails, the form must come back with the text in it (an admin). |
| Agreed | By the user on 2026-10-29. |

## Header unread count: when it could not load (2026-10-29)

Agreed with the user point by point: the sixth state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Error" group. The inbox in
the header when the unread count could not load, the name known (`home-unread-failed`).

| Point | Decision |
|---|---|
| What | A grey "?" where the count goes, and the inbox's name for screen readers "Messages, could not check for new ones". So it never reads as "nothing new", which looks like no number at all (`messages-all-read`). No "Try again": the inbox opens the messages page, and the next page checks again. |
| Against the proposal | The proposal shows no number and "Messages", as before the check: six found that a false "nothing new" when matches are arranged by message. |
| Players | No number 2.9, the grey "?" 3.4; six picked the "?", three no number. The colour-blind player can hardly tell the grey "?" from an orange "2" in the small circle; three read "?" as a help icon. |
| Not taken | A dashed ring instead of the filled badge, to differ by shape, not only by colour; no number with the name alone (one). The user took the "?" as rated. |
| Later | Five asked for the same words on hover ("Could not check for new messages"); the screen reader user for a shorter name, "Messages, unread count unknown". Two thought the browser remembers the last count; it remembers the name only (`home-account-remembered`). |
| For the app | Done on 2026-11-12 for the count alone: its own frame loads it after the page and shows this "?" when a load fails (see "Header unread count: loaded and refreshed"). The name and the account still come with the page ("Header account: before the check"). |
| Agreed | By the user on 2026-10-29. |

## Online now: without a connection (2026-10-30)

Agreed with the user point by point: the first state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Offline" group. "Online
now" on a page opened without a connection: the page comes from the browser's cache and the
browser reports no connection (`players-offline`).

| Point | Decision |
|---|---|
| What | The line of a failed load with the reason: "Could not load who is online: no connection.", with "Try again". No "Server Tracker", which leads nowhere without a connection. No box, no colour, no icon; the spinner has stopped; nothing is announced. |
| Nothing by itself | Nothing loads when the connection comes back; only "Try again" loads, so a load by itself and a press never race (the user). So the words promise nothing: "will load when you are back online" would promise a load that never comes (the user: no false promises). |
| Try again | As after a failed load: the loading line and focus on the heading, then the list, this line while the browser still reports no connection, or the line of a failed load. |
| Against the proposal | The proposal shows an amber box, announced, with "No connection. Who is online will load when you are back online.", but loads nothing when the connection comes back. |
| Players | As a failed load 2.0, "No connection" and a load by itself when back 4.8, the same with "Try again" 3.0; all nine picked the load by itself. All nine found that "Try again" and "Server tracker" lead nowhere offline. |
| Not taken | The load by itself when the browser reports the connection back, as rated. One note at the top of the page with the time the page is from, the boxes saying only "Loads when you are back online.", which all nine proposed unasked; two admins wanted the line of a failed load if that load fails, the screen reader user one polite "Back online." for the page. The user chose loading by hand only. |
| Later | Whether the page says that it comes from the cache, and from when: all nine worried that cached results and ratings may be old; not decided. The screen reader user's button name, as after a failed load. |
| For the app | In the app since 2026-12-11: a failed load while `navigator.onLine` is false shows this line (the `offline` template of `components/live_part_states.html.twig`); a page opened offline fails its first load at once and so shows it too. No listener on the `online` event. Before: "Online now" is rendered with the page today. |
| Agreed | By the user on 2026-10-30. |

## Online now: when the connection is lost (2026-10-30)

Agreed with the user point by point: the second state of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Offline" group. "Online
now" when the connection was lost after the list loaded (`players-stale`).

| Point | Decision |
|---|---|
| What | The grey dot, then right under the heading one quiet grey line, "Not updated for 8 min: no connection.", with "Try again"; the list stays below it as it was. "Updated … · Server Tracker" at the bottom goes: the line says the age, and the tracker leads nowhere offline. No box, no colour, no icon; not announced. |
| The age | In minutes, counting on in the browser (8 min, …, 2 h, 1 day), rounded as relative times are, never under a minute. The `<time>` holds the moment of the last update. Counting is the clock only; it loads nothing (the user). |
| Nothing by itself | While the line shows, nothing loads, also not when the connection comes back; only "Try again" loads, and the line stays until then. Taken over from the user's rule for failed parts, as for a page opened offline. |
| Against the proposal | The proposal keeps the live dot and puts an amber box with a triangle above the list, announced: "Not updated since Sun 27 Sep, 22:00 UTC+2: no connection. The list below may be out of date." |
| Players | The proposal's look with "Try again" 2.8, the line on top 4.6, the same line at the bottom 2.2, the list gone as when opened offline 2.6; eight picked the line on top, the colour-blind player the amber box (box, triangle and bold catch her eye without colour; the line is too quiet for her). Eight saw the green dot contradict the amber warning. All nine found the line at the bottom out of sight under a long list on phones, and dropping the list a waste of a list that is still mostly right. All nine stumbled over "Sun 27 Sep, 19:52 UTC". |
| Not taken | The time of day instead of or beside the minutes ("since 19:52 UTC", three asked for both): it stays true without counting, but needs a look at the own clock, and both make three lines on a phone. |
| Later | The screen reader user: the note in the heading too, as jumping with H to "Owl CTF" skips the line; a reply such as "Still no connection." when "Try again" finds none. The league admin: drop the list after about 30 minutes; fade the list a little on phones. What the line shows while "Try again" loads, and where focus goes. None decided. |
| For the app | In the app since 2026-12-11: the `offline` event after the list loaded shows the line above the frame (`templates/pages/user/list.html.twig`, `live_frame_controller.js`, target `stale`); a timer counts the age each minute, from the moment the servers answered (`data-updated-minutes`). "Try again" keeps the list and the line until the new list is there; the focus goes to the heading, as in every lazy part, and a retry that finds no connection is said once in the status line. The list refreshes by itself since the same day; a load that fails while online keeps the list too (see "Online now: it refreshes by itself"). Checks: `tests/e2e/lazy_parts.spec.ts`. |
| Agreed | By the user on 2026-10-30. |

## Online now: it refreshes by itself (2026-12-11)

Agreed with the user on its own, in the app only: the reference's pages do not move.

| Point | Decision |
|---|---|
| What | The list loads again 5 minutes after it last loaded, only while the tab is visible; a tab shown again after a longer time loads at once. Between two loads "Updated 2 min ago" counts on. Nothing is announced. |
| Why 5 minutes | The game servers are asked at most every 5 minutes, and the inbox count has the same beat (the user, 2026-12-11). |
| What stays | A refresh closes nothing: a group that was open stays open, also when the evening has become busy meanwhile; a closed one stays closed. The focus stays on its card or button, or goes to the heading when the player has gone. |
| When it fails | The list stays, with the line of a lost connection. If the connection is there, the line gives no reason: "Not updated for 8 min." From then on only "Try again" loads, as in every failed part. |
| Not configurable | The interval is one value in the code (`templates/pages/user/list.html.twig`), no setting. Four independent experts were asked (Symfony maintainer, league admin, frontend and accessibility, five players in roles): nobody needed a setting for the site or for admins. It also depends on two other values, the servers' check interval (`ServerListService`) and the silence after two missed checks (`OnlineNowService::SILENT_AFTER_MINUTES`). |
| No pause button | Decided by the user on 2026-12-11. The accessibility expert and three of the five player roles wanted one, and WCAG 2.2.2 (level A) asks for a way to pause content that updates by itself, so the list does not meet that criterion. Against it: one quiet change every 5 minutes hardly disturbs, and the button would add clutter. |
| Checks | `tests/e2e/lazy_parts.spec.ts` |

## Online now: a game server that does not answer (2026-10-30)

Agreed with the user point by point: the state "A game server does not answer" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Partial data" group.
One game server has not answered for 18 minutes; the others answered (`players-server-silent`).

| Point | Decision |
|---|---|
| What | One quiet line like a server with nobody on it: "Owl CTF 2 league.bzflag.example:5155 no answer for 18 min". No heading, no count, no names, no "?". The rest of the box, its live dot and "Updated 1 min ago · Server Tracker" stay. |
| The age | Rounded as the age after a lost connection (18 min, 5 h, 3 days); the `<time>` holds the moment of the last answer. |
| Against the proposal | The proposal keeps the server's heading with a "?" for its count and says "Last answer 18 min ago. Its last count, 2, is not added to the total." This box has no total. |
| Players | The proposal's "?" with "No answer for 18 min. 2 were playing then." 3.3, the line 3.8, the last list kept with its age 2.3, leaving the server out 1.0; four picked the "?", four the line, the referee the last list with a "?" instead of "2 playing". Six found the "?" looks like a help icon (as on the inbox), too small to read, or is read as "question". All nine read the kept list as live (one would message tankgirl or join a dead server), and found a silently missing league server worse than any note. |
| Not taken | The line with the last count, "not answering for 18 min; 2 were playing then", which seven wanted in some form (the user took the line as rated). Three preferred "not answering" to "no answer", which can sound empty. |
| Later | Three asked for the last players' names as grey text; the referee for disputes over a match cut off. After a long silence five would rather read "since 19:42" than the age. The league admin: show the line only after a few minutes of silence, so a server that misses one check does not flicker. Both admins: tell admins some other way than this line. None decided. |
| For the app | In the app since 2026-12-11: `lastPlayerUpdate` is the time of the last answer, and a server silent for 10 minutes (two check intervals, so one missed check does not flicker; the user, 2026-12-11) shows this line instead of its count and players. |
| Agreed | By the user on 2026-10-30. |

## Online now: a server that reports a count only (2026-10-30)

Not taken, by the user: the state "A server reports a count, not names" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Partial data" group.

| Point | Decision |
|---|---|
| Why not | The website asks a game server for its players in one query (`Bzfutils::query()`), and BZFlag sends each player with their callsign. A server that reports only a count does not exist with today's protocol; a count without (all) names comes only from an answer that breaks off (a read error, or more than about 61 players, as the query stops after 64 packets). |
| Open | What "Online now" shows for such a broken-off answer is not decided. |
| Agreed | By the user on 2026-10-30. |

## Online now: a callsign without a league account (2026-10-30)

Agreed with the user point by point: the state "Player not in the league on a game server" of
the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Partial data"
group. On Practice, besides blinkfast, plays "roadkill", a callsign that matches no league
account (`players-guest`).

| Point | Decision |
|---|---|
| What | A card like the others, after the league players: a grey "?" in place of the initial, the name in bold without a link (there is no page), and "no league account" under it. No team. The server counts it ("Practice 2 playing"), so the count matches the game. |
| No league account | The website knows only that the callsign matches no account: it may be a newcomer, a visitor, or a member under another callsign. "Not a league player" would claim more and can read as an accusation; all nine asked for "no league account" (the user). |
| Hover | The card has nothing to open, so it does not light up as the others do. |
| Callsigns | Free text from the game: escaped, never a link. |
| Against the proposal | The same card; the proposal says "not a league player". |
| Players | The card 4.0, a grey line "Also playing: roadkill, …" under the cards 4.1, counted without the name 2.6, left out (the server counts league players only) 1.3; five picked the card, four the line. The screen reader user gave the card 5: the heading's count and the list's items agree. All nine wanted the name (a newcomer to recruit, an old friend under a new name, someone avoiding a ban) and found leaving it out a wrong count. |
| Not taken | The line under the cards, which keeps a full public server short (the user took the card). A plain initial instead of the "?" (the colour-blind player); three found the "?" looks like a help icon or an error. |
| Later | Many callsigns without an account (four): show a few, then "and 7 more". A rude callsign would stand on the league's page (two). None decided. |
| For the app | In the app since 2026-12-11, for viewers who see the servers. The query gives each player's callsign (`Bzfutils::query()`); a callsign that matches no account gets this card. The referee warned of the reverse: someone using a league player's callsign would show as that player with their team. Decided on 2026-12-11: matched by name, on the league's own servers only; see `docs/domain/servers.md`, "Business rules". |
| Agreed | By the user on 2026-10-30. |

## Rating line: a rated match without stored ratings (2026-10-30)

Not taken, by the user: the state "A rated match without stored ratings" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Partial data" group (a
dashed gap in the rating line).

| Point | Decision |
|---|---|
| Why not | Ratings are derived data. Team ratings are applied on every create and edit and the later chain is replayed (`MatchRatingService`); old participations without player ratings are filled by `app:rating:replay`. No gap stays. |
| Already decided | A rated match without the other side's line-up leaves the player ratings as they were, on purpose: the match page says so ("Match page: players not recorded"), the player's row says "not rated", and the player's line takes no step there. |
| Agreed | By the user on 2026-10-30. |

## Roster: 17 members and a long callsign (2026-10-31)

Agreed with the user point by point: the state "A roster of 17, one callsign of 30 characters"
of the [`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Overflow" group,
with its callsign "xX_ThunderPyramidTeleporter_Xx" (`team-roster-17`).

| Point | Decision |
|---|---|
| Problem | A callsign never broke. The long one made the roster wider than its frame: at 375 and 320 px the Rating column was out of view for every member until the frame was scrolled sideways (111 and 166 px). At 320 px the normal roster already scrolled by 32 px, the ratings cut at the edge. |
| What | A callsign breaks inside its cell, at its own seams first: after "." or "_", and before a capital that follows a small letter, only with three letters or more on each side (`callsign()`, `<wbr>`). In the middle of a word only when a piece does not fit (`overflow-wrap: anywhere`; at 320 px "Teleporter_X / x"). The roster then fits at 375 and 320 px, every rating in view, with 8 members as with 17. |
| Seams | "candido. / herzog", "xX_Thunder / Pyramid / Teleporter_Xx". No break in "mo.otto" or "Zoë_K". `<wbr>` adds no sign: a copied callsign stays exact, and a screen reader reads it whole. |
| Players | Never break (as before) 1.2, any callsign may break 3.7, only callsigns wider than 8rem 3.0; six picked "any", three "only long ones" (the league admin, the veteran, the referee: a callsign is identity, compared letter by letter). All nine asked for the seams first and the middle of a word only as a last resort, no lone letters, and no added hyphen. |
| Not taken | Breaking at seams only, never in a word: a piece that does not fit makes the roster scroll again (here 32 px at 320 px, the rating cut). The user took the seams with the fallback. |
| Changes | The roster on every team page (`.roster .player-cell__name`). The wide-table checks now use the record against each opponent, which still scrolls at 320 px. |
| Later | At 320 px the small line under the name wraps word by word ("United / States / · 5 min ago"), and the dot can start a line (five). Ideas: keep the dot with the word before, the flag without the country name, or the rating in that line (the veteran). Other places with callsigns (the members under Edit break anywhere, "xX_ThunderPyramidTel / eporter_Xx"; the player list) are not changed. |
| Checks | `design/_tools/test_pages.py` (the seams, every callsign read whole, the page of 17), `design/_tools/test_teams.mjs` (the roster fits its frame at 320 and 375 px with every rating in view; new lines start at seams). |
| For the app | Done (2026-11-27), after five reviews (frontend, design, maintainer, accessibility, seven players) asked whether own seams are needed at all: four of five yes (CSS cannot find them; the players 4.3 against 2.0 for breaking anywhere), the accessibility review would have kept "anywhere". The `callsign` filter (`src/Twig/Extension/CallsignExtension.php`, the same cases as `callsign()` here) on the roster's link, `overflow-wrap: anywhere` on the link. The roster was 26 px too wide at 320 px even with short names (the Captain badge and the cells' padding in a card with 2rem padding); three of five chose the card without padding on phones over tighter cells (players 4.1 against 3.4), so below 36rem the roster card has no padding and the table no frame of its own: the card is the one frame, the cells' padding the inset. Wide screens unchanged. The captain's Remove column still scrolls on phones, until removing moves to Edit. Checks: `tests/Twig/Extension/CallsignExtensionTest.php`, `tests/Application/TeamRosterCallsignTest.php`, `tests/e2e/team_show.spec.ts`. |
| Agreed | By the user on 2026-10-31. |

## Match page: long team names (2026-10-31)

Agreed with the user point by point: the state "Long names in a result with many sides" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Overflow" group, with
the 46 characters of "Schmidt-Oberhausen Flag Runners and Associates" in the result and
"Halvorson-Gulgowski" as the winner (`match-6-long`).

| Point | Decision |
|---|---|
| Problem | A hyphenated team name never broke (`.nobr`). At 320 px "Halvorson-Gulgowski" ran into its score ("Halvorson-Gulgowski9") and out of the headline; the proposal's state ran into its "7" ("and7"). |
| What | In the headline and the result a hyphenated name stays whole while it fits its line; a longer one breaks after its own hyphen ("Halvorson- / Gulgowski"). A name without a hyphen or a space (up to 50 characters) breaks anywhere as a last resort. No sign is added. "Leffler-Stark" stays whole at 320 px. |
| Players | Never at the hyphen (as before) 1.0, at the hyphen only when needed 4.8, shortened with "…" 1.9; all nine chose the hyphen. Six asked for the last-resort break, or a name without a hyphen would run over again. Two: never add a hyphen of our own. Two found "Halvorson-" at the line end looks like automatic hyphenation, acceptable because the name stands whole on wider screens and on the team page. The screen reader user: in the headline break at spaces first, then at the hyphen (it does). |
| Not taken | Shortening with "…": the result page needs the full names, "Schmidt-Ober…" leaves the reader guessing, and a winner cut in the headline weighs most. |
| Changes | The words of a headline spread differently over its lines, also where every name fits: the same number of lines, no name broken (`match-6`: "Treutel-Olson won 9–7 / ahead of Leffler-Stark / and 4 other teams"; at 320 px `match-6` and `match-3` start with the winner alone). The old spread cannot be kept while a long name breaks; accepted by the user. Tables and every other place keep a team name on one line: the record against each opponent still scrolls at 320 px. |
| Later | A long team name in other places (tables, cards) is not changed; the home page's results table at 320 px stays open (see "Team names up to 50 characters"). |
| Checks | `design/_tools/test_pages.py` (the page, its headline and names), `design/_tools/test_match.mjs` (at 320 and 375 px nothing runs into a score or off the page, also with names without a hyphen; a name breaks only after its own hyphen; short names stay whole), `design/_tools/test_teams.mjs` (team names in tables stay on one line at 320 px). |
| Agreed | By the user on 2026-10-31. |

## Player page: many matches, pages of 10 (2026-10-31)

Agreed with the user: the state "Many matches: pages of 10" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Overflow" group. The
team page has it since 2026-10-25 ("Team page: recent matches"); the player page's list stopped
after 10 matches without a way to the older ones (`player-many-matches`: candido.herzog in 14 of
Treutel-Olson's 15 matches).

| Point | Decision |
|---|---|
| What | The player's recent matches page by 10 as the team page's do: "Matches 1–10 of 14", Previous · 1 · 2 · Next (on phones Previous · current page · Next); the links keep the order. Up to 10 matches have no page links. Both lists use one helper (`match_pages()`). |
| As in the proposal | Its player page uses the same list with pages of 10. Sorting applies to all matches, not to the page on screen: each order is a server answer, and a sort link starts again at page 1. |
| Data | candido.herzog played every Treutel-Olson match but #6: 8 won, 2 drawn, 3 lost, the three-team match not counted. Their rating goes from 1200 to 1240, the roster's, through +9 in #20 as on the match page; the lowest was 1174. |
| Players | Not asked: the same paging as on the team page, agreed before. |
| For the app | The player page has no list of matches yet (`templates/pages/user/show.html.twig` shows "Matches played" only); when it gets one, it pages as the team's (`TeamFormService::MATCHES_PER_PAGE`). Done on 2026-12-11: "Recent matches (N)" with "Matches with … in the line-up.", the team page's list as one partial (`components/match_list.html.twig`) seen from the player: "Won 5:3 for T against X" (`TeamMatchRowViewData::$side`), "Their rating" with the player's own change, sorted and paged by 10 in its own frame (`TeamFormService::getPlayerPageViewData`, `MatchParticipationRepository::findPlayerHistory`). On phones the change stands under the match since the same day (see "Team page: recent matches"). Checks: `UserShowPageTest`, `tests/e2e/player_matches.spec.ts`. |
| Found while checking | A table that was wide once stays wide, in the reference only and from before: in the wide state the frame's padding moves to the table (`margin-inline: 1rem`) while the table keeps `width: 100%`, so it is 2rem wider than its frame and never fits again. After the window goes from 1280 to 320 px and back, the team page's matches and opponents tables scroll by 32 px with a shadow; a web font that loads late does the same to a single shot (the roster, `player-admin`). The app's `_tables.scss` does not move the padding. Fixed the same day: see "Wide tables: a table that was wide fits again". |
| Checks | `design/_tools/test_pages.py` (the count, the first ten newest entry first, the page links, the statistics and the rating fit the roster and the match page; three matches have no page links). |
| Agreed | By the user on 2026-10-31. |

## Wide tables: a table that was wide fits again (2026-10-31)

Found while checking the player's pages of 10 (see above), fixed at the user's word.

| Point | Decision |
|---|---|
| Problem | In the wide state the frame's padding moves to the table (`margin-inline: 1rem`), so the shadow strips stick to the frame's sides. The table kept `width: 100%`, so it was 2rem wider than its frame and stayed wide for good. After the window went from 1280 to 320 px and back, the team page's matches and opponents tables scrolled by 32 px at 1280 px; a web font that loaded late did the same to single shots. |
| What | In the wide state the table is `calc(100% - 2rem)` wide, the room its margin needs. A table is wide exactly when it would not fit without the move, so it fits again as soon as its frame grows. |
| Changes | A wide table is no longer wider than it has to be: the player list at 320 px scrolls by 22 px instead of 32, with "Last seen" in view, and its rows wrap a little more. Tables that are wider than their frame anyway look as before. |
| For the app | `_tables.scss` does not move the padding, so it does not have this fault. |
| Checks | `design/_tools/test_wide_tables.mjs` (a table that was wide at 320 px fits again at 1280 px). |
| Agreed | By the user on 2026-10-31. |

## Online now: a busy evening (2026-11-04)

Agreed with the user point by point: the state "Many people online (32)" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Overflow" group, on the
player list (`players-crowd`: 13 on Owl CTF, 9 on Owl CTF 2, 2 on Practice, 8 only on this
website).

| Point | Decision |
|---|---|
| Where | The proposal's rule ("compact lists stop after six names and link to the full list") is for a small "Online now" box on the home page, which this reference does not have yet ("Home page": Online now comes later). It stays for that box. The player list shows everyone; with 32 nothing overflows, but on a phone "All players" starts after 3.4 screens instead of 1.6. |
| What | Above 12 people online every group is closed, on every width. Its heading holds a button over the whole first line: an arrow, the name, the count, "playing", and how many of the viewer's team are in it ("3 of your team", "you and 1 of your team"). The address stays below as text, to be copied. A tap opens the cards; the arrow turns down. Up to 12 online nothing changes. On a phone (375 px) "All players" starts at 860 px. |
| Markup | A button inside the `<h3>` with `aria-expanded` and `aria-controls`, not a `<summary>`: a heading inside a summary can lose its role, and the screen reader user moves by headings. The cards wait in a wrapper with `hidden="until-found"`, so a search in the page finds a name and opens its group (`beforematch` keeps the button in step). The wrapper has no display of its own: the list's flex would show it again where "until-found" is unknown (Safari, where it is plain hidden and the button still works). `js/online-groups.js`, loaded only where a group is closed. |
| Players | All cards (as before) 2.9, groups closed with the count 3.2, six cards per group and "Show all N" 3.0; five picked closed groups, two each the others. All nine want every group open on a quiet evening (8 online); five said above about 12. Six missed their team in a closed line, hence its part in the line. Three found the arrow small and the wide line not obviously tappable: the whole line is the button and lights up on hover. |
| Not taken | Six cards per group: the first six are not sorted by team, so a team mate or a player without a team falls behind the button by chance (five). Closing on phones only (two found every card fine on a desktop): one rule for every width (the user). Closing per group above 6: a small group would need a tap, and a quiet evening could close. |
| Later | "also on this website" and "not on this website" are small grey words that are easy to swap, and "not on this website" reads like "not a league member" (seven). Cards sorted by team, so a match's line-ups stand together (the referee, the captain). Keeping a group open across visits (the screen reader user). The pale count pill read like a server number (the new player). |
| Found while checking | A callsign of 30 characters ("xX_ThunderPyramidTeleporter_Xx") does not break in a card and makes its column wider than the box on phones, by 66 px at 320 px, with one such player already. Fixed the same day: see "Online now: a long callsign". |
| For the app | In the app since 2026-12-11: the fragment carries the closed groups above 12 people (`OnlineNowService::OPEN_UP_TO`, counting each server's own count and the website players); `online_marks_controller.js` opens and closes them, follows a search in the page (`beforematch`), and adds "3 of your team". |
| Checks | `design/_tools/test_pages.py` (32 in four groups; each heading holds a closed button with its list; the button's words; the address outside; 12 online open, 13 closed; the script only where it is needed), `design/_tools/test_players.mjs` (the player list starts within about one phone screen; a tap opens and closes a group; the whole first line is the button on phone and desktop; a found name marks its group open). |
| Agreed | By the user on 2026-11-04. |

## Online now: a long callsign (2026-11-04)

Agreed with the user: found while checking "Online now: a busy evening". A callsign of 30
characters ("xX_ThunderPyramidTeleporter_Xx", Treutel-Olson as on the roster of 17) on Owl CTF
on an ordinary evening (`players-long-callsign`).

| Point | Decision |
|---|---|
| Problem | A callsign in a card never broke. One long callsign made its column wider than the box on phones, so the cards reached past it: 66 px at 320 px, 11 px at 375 px. |
| What | As in the roster ("Roster: 17 members and a long callsign"): a callsign breaks at its own seams first (`callsign()`, `<wbr>`), in the middle of a word only when a piece does not fit, with no sign added. In every card of "Online now", a callsign without a league account too. At 320 px "xX_ThunderPyramid / Teleporter_Xx". |
| Short names | The name does not shrink while it fits the card (`flex-shrink: 0`, `max-width: 100%`): with `overflow-wrap: anywhere` alone a short one broke before its team wrapped ("Zoë_\|K", "Saxifr\|age"). With `break-word` instead, a name without seams pushed its card up to 88 px past the box. |
| Changes | Every callsign in a card gets its seams; on the existing pages nothing moves (2 to 4 pixels of smoothing where a seam splits the text). |
| Found while checking | A hyphenated team name in a card breaks at its hyphen at 320 px ("Treutel- / Olson", "Halvorson- / Gulgowski"), on the player list as it was: the cards do not keep the hyphen together as the rest of the site does (`team_name()`). A point of its own. |
| Checks | `design/_tools/test_pages.py` (the long callsign's seams, every callsign of the player list read whole with its seams, a callsign without an account too), `design/_tools/test_players.mjs` (at 320, 375 and 1280 px no card reaches past the box and new lines start at seams; a callsign without seams breaks rather than run over). |
| For the app | In the app since 2026-12-11: every card of "Online now" writes its callsign with `callsign` (`src/Twig/Extension/CallsignExtension.php`). |
| Agreed | By the user on 2026-11-04. |

## Team page: 64 rated matches (2026-11-05)

Agreed with the user point by point: the state "64 rated matches" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Overflow" group
("Above 30 matches the step dots go; the ledger pages by 20"). A long-running team
(`team-many-rated`: Treutel-Olson with 64 rated matches, one every ten days from 5 Jan 2025 to
27 Sep 2026, from 1200 to 1506) and the same page with 20 rows chosen (`team-many-rated-20`).

| Point | Decision |
|---|---|
| Dots | The line keeps a dot per match up to 25 matches, and only while a step is at least 8 units wide, as before. A longer line is plain, like a price chart. With 64 matches the dots were still apart on a desktop (8 units a step) and looked like a string of beads. The tooltip works the same without dots. |
| Ledger | Above 20 matches, "Rows per page" (20, 50, 100; 100 by default) stands above the folded list, outside the part a choice loads again. Page links of their own ("Pages of the rating changes", `?ledger_rows=20&ledger_page=2#team-ledger`) follow the list when there are more matches than rows. With 64 every match fits at 100, so the default shows no page links. Up to 20 matches there is neither, as before. A choice in the address opens the fold. Without JavaScript a "Show" button sends the choice. |
| Limit | Only 20, 50, and 100 count; any other value gives 100, so a page never holds more than 100 rows (the user's idea, as the Symfony review advised: no control asks for more, and fewer addresses suit the planned cache). |
| Players, first round | Asked about the proposal's two rules. Dots at 64 matches: all eight who see the line chose a line without them. The list: pages of 20 six, all 64 rows three. The three wanted Ctrl+F over every row, a check from row to row, and no second set of page links. |
| The user | No dots, like a price chart; pages, but the reader chooses, 100 by default; a choice loads only the list. |
| Players, second round | Asked about these two decisions. All nine agreed to the line, but six wanted the dots kept for a usual team (up to about 20 to 30 matches): without them two similar steps merge, and "one step per match" cannot be counted. Hence the user's 25. All nine agreed to the list; eight found 100 right, and the new player would rather have 20 on a phone. |
| Reviews | Frontend and Symfony reviews approved with changes, taken over: the choice outside the frame; no-JS button; `autocomplete="off"` (Firefox brings back an old choice); own address parameters (`ledger_page`, `ledger_rows`), so the list does not clash with "Recent matches" and its `page`. The rest is in `docs/design/daylight.md` ("Rating ledger pages"): focus, the status line in words, loading, failure, and a page past the end. |
| Not taken | The proposal's limit of 30 matches for dots (the user chose 25). Pages of 20 without a choice. A limit of 1000 rows. |
| Later | The phone page links show only "Previous · 1 · Next", with no page count and no way to the oldest page (seven); this affects every list with pages. NVDA reads "Matches 1–20 of 64" as "120 of 64" (the screen reader user): words, "1 to 20". The tooltip's "now 1331" clashes with "1506 now" at the line's end ("after 1331", six), and its "#30" is not in the list (a date would help, six). "the lowest was 1200" only repeats the start (the screen reader user). Nothing says that the line can be pointed at or tapped (four). The same matches stand twice on the team page, in "Recent matches" and in the fold ("which one counts?", eight). |
| For the app | In the app since 2026-12-11: no dots above 25 matches (`RatingLineViewData::MAX_DOTS`); the choice and the pages (`LedgerRowsEnum`, `TeamFormService::getTeamPageViewData`, the frame `team-ledger`, `components/pagination.html.twig` with `pageParam`), with `ledger_pages_controller.js` for the spinner, the focus, the status line and the notice "Could not load the matches." with "Try again". The script follows a link instead of sending the form, as a form on its way locks the page's other forms. Checks: `TeamLedgerPageTest`, `RatingLineBuilderTest`, `tests/e2e/team_ledger.spec.ts`. |
| Checks | `design/_tools/test_pages.py` (25 matches keep their dots, 26 have none; the long team's head, statistics, sentence, no dots, the closed fold with 64 rows newest first and no page links, the choice and its place, the no-JS button, the status line; with 20 chosen the open fold, 20 rows, and page links of their own; a usual team has neither), `design/_tools/test_teams.mjs` (at 320, 375, and 1280 px the choice stands on one line in the panel, at 48 px, with the page links inside). |
| Agreed | By the user on 2026-11-05. |

## Big numbers (2026-11-05)

Agreed with the user point by point: the state "Big numbers" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Overflow" group (a
27:25 result with ratings far from the start, the rank images for 1700 and 1000, "99+" for 120
unread). Two pages: `match-big-numbers` (a 45-minute match won 27:25, 1735 → 1751 and
1571 → 1555, seen by "player" with 120 unread) and `teams-big-numbers` (the league table from
1735 down to 1060, the spread of an archived league table, `TEAMS_WIDE`).

| Point | Decision |
|---|---|
| Already fine | The match page, the match list, and the league table hold 27:25 and ratings around 1700 at 320 px without running over; a rating has four digits like 1200. Every rank image from 700 to 1900 is in the specimen. |
| Inbox badge | From 100 on the badge says "99+", as in the proposal: it never grows past three characters ("1234" covered the envelope completely). The link's name keeps the count ("Messages, 120 unread"). Up to 99 nothing changes. |
| Pages | The players chose B, 9 to 2 (the nine, then one player with protanomaly and one with deuteranomaly): the match page and the league table, which everyone opens daily and whose last row on a phone is already tight. The two who chose the match page alone said a four-digit rating is no wider than 1200. Nobody wanted a check of the badge alone. |
| Found while checking | In the league table at 320 px, as on `teams` before: a hyphenated team name breaks at its hyphen ("Treutel- / Olson"; elsewhere in tables it stays whole), and "last match 22 Sep" splits between day and month ("Sep" alone on a line, six players). Points of their own. |
| Later | "99+" still covers most of the envelope (four players); the proposal sets the badge beside the icon. Worth watching, not seen to break: over 1000 matches beside a long name, swings like ±38, ratings below 1000, scores like 31:4. No thousands separators: in a German setting NVDA reads "1,735" as "one comma seven three five" (the screen reader user). |
| For the app | Done on 2026-11-12: "99+" from 100, the name with the exact count (`templates/components/inbox_link.html.twig`). The tables need nothing. |
| Checks | `design/_tools/test_pages.py` (99 and "99+" from 100 with the exact count in the name; the match page's scores, ratings, length, and badge; the table's first and last rating with their rank images), `design/_tools/test_match.mjs` (at 320, 375, and 1280 px no name runs into its score, each rating on one line inside its row, the badge holds "99+"), `design/_tools/test_teams.mjs` (every rating in view, no sideways scroll). The browser checks passed at once: they guard what already fits. |
| Agreed | By the user on 2026-11-05. |

## Web fonts blocked (2026-11-05)

Agreed with the user point by point: the state "Web fonts blocked" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group.
The proposal keeps the same fallbacks as Daylight (Verdana, then the system font; Menlo for
numbers) and adds a picture of the home page without them. Checked with real Verdana and
Menlo from a Mac on all 69 pages at 320, 375, and 1280 px: Verdana is 17 % wider than Atkinson
Hyperlegible Next (bold 20 %), phone pages grew by up to 565 px, and the date field on
`match-create` ran 8 px out of its card at 320 px. The test browser has no Verdana; its
fallback is a narrower CJK font, so a picture taken there would have shown none of this.

| Point | Decision |
|---|---|
| Fallback | Verdana scaled to the room the web font takes, as common for fallbacks that should not move the page ([Chrome](https://developer.chrome.com/blog/framework-tools-font-fallback), [Shopify](https://shopify.dev/docs/storefronts/themes/best-practices/performance/reduce-cls-font-swapping)): four faces "Atkinson Hyperlegible Next Fallback" from `local()` Verdana, regular `size-adjust` 86.8 %, bold 83.8 %, with the web font's ascent (0.98) and descent (0.32) and no line gap. The user chose this over a test or a picture alone. With it, no page runs over and phone pages stay within −157 to +89 px of the web font's height; the same fallback shows while the font loads, so text jumps less. |
| Stack | "Atkinson Hyperlegible Next", "Atkinson Hyperlegible Next Fallback", Verdana, system-ui, sans-serif. Plain Verdana stays behind the scaled one for where `local()` is refused (frontend and Symfony reviewers). The mono stack stays: Menlo is 5 % narrower than Atkinson Hyperlegible Mono. |
| Measured | `design/_tools/fallback_metrics.mjs`: width of all text in the body font on every page, in Atkinson and in Verdana, per weight class (128,000 regular and 30,000 bold characters); line metrics from the browser. Verdana may not be committed, so it runs with Verdana copied into `var/fonts/`. Measure again when the font changes. |
| Date field | The user chose to fix it here: a field fits its column, not its content (`min-width: 0` on `.input, .select`). Even with the web font, the date field at 320 px took 19 of its card's 20 px padding. The page check did not see it, as it only compares the page with the window. |
| Legibility | The scaled Verdana's x-height is 5 % below the web font's (bold 8 %); Verdana's open shapes and distinct I/l/1 make up for it (designer). Browser zoom and text size still apply. |
| Normal view | With the web font, only `match-create` at 320 px looks different (the date field); the other pages are pixel for pixel the same, with Verdana and Menlo installed. |
| For the app | Done (2026-11-27): `assets/styles/themes/_daylight.scss` has the four faces after the Atkinson faces, and the stack in `--font-family`; the themes that use Verdana itself stay as they are. `assets/styles/components/_forms.scss`: `min-width: 0` on `.form-input`, `.form-select`, `.form-textarea`, `.form-multiselect`; in a grid column of 120 px a date field took 275 px without it. CSP, Sass, and AssetMapper need nothing: `local()` loads no file. Checks: `tests/e2e/fonts_fallback.spec.ts`. |
| iPhone | Checked on 2026-11-28 in the iOS 27 simulator (iPhone 17, Mobile Safari: the WebKit and system fonts of an iPhone), on all 93 pages with the web font taken away. Safari takes `size-adjust`: the scaled face is exactly 0.868 (bold 0.838) of Verdana's width. It ignores the line metrics, as expected ([support](https://caniuse.com/mdn-css_at-rules_font-face_ascent-override)): at 100 px with `line-height: normal` the line box is 107 px, not 130; the pages set their own line height, so this changes little. Page heights against the web font: −38 to +51 px at 375 px, −76 to +117 px at 320 px; no page wider than the window. Not tested: whether Lockdown Mode, which keeps the fallback for good ([Apple](https://support.apple.com/en-us/105120)), also refuses `local()`; then plain Verdana stands in, and at 320 px pages grow by up to 583 px and one, `message-invitation`, is 20 px too wide. Low risk, as few use Lockdown Mode, and that page is too wide with the web font as well ("Messages: nothing past the card at 320 px"). |
| Later | Points of their own: the smallest bold labels (tab bar, 12 px) are below the 14 px floor already; devices without Verdana (Android, many Linux desktops) keep their system font unscaled. |
| Checks | `design/_tools/test_pages.py` (the four faces, their size and line metrics, the stack, the mono stack unchanged), `design/_tools/test_fonts.mjs` (the faces reach the browser with every value; the stack as computed), `design/_tools/test_forms.mjs` (at 320 and 375 px no form field reaches into its card's padding). All three were red first. |
| Agreed | By the user on 2026-11-05. |

## Rank image does not load (2026-11-05)

Agreed with the user: the state "Rank image does not load" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group.
Daylight already draws the rank image as the proposal does: a CSS mask in ink, inside
`@supports`, so browsers without masks paint nothing.

| Point | Decision |
|---|---|
| Already fine | With the rank images blocked, the league table at 375 px shows an empty place in Chromium, Firefox, and WebKit, never a square; the place keeps its 22 × 22 px, so the numbers do not move. |
| Adopted | A browser check that guards this, and one sentence in the "Rank images" rules. No example page: the state needs a blocked file, not other data. |
| For the app | Nothing: `assets/styles/components/_rank.scss` uses the same mask inside `@supports`. |
| Checks | `design/_tools/test_ranks.mjs`: the rank images blocked, the first three places look the same as with the image hidden, and the first five numbers stand where they stand with the images; in all three engines. It passed at once, as it guards what already holds; with the mask removed (a square) it failed in all three. |
| Agreed | By the user on 2026-11-05. |

## Flag does not load (2026-11-05)

Agreed with the user point by point: the state "Flag does not load" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group.
The proposal gives every flag an empty alt text and a fixed size, and its script hides a
picture that fails. In Daylight the lists already had both; the player's head did not: its
flag said "Germany flag" and grew with its alt text, so a flag that failed showed a
broken-picture icon over a cut-off "Ge / fla" (Chrome, Firefox) or a "?" (Safari).

| Point | Decision |
|---|---|
| Players | Asked blind, all ten chose a script that hides a failed flag and keeps its place (B), over the browser's own sign (A) and no flag in the head (C): "Ge fla" and the broken icon read as a broken site; the country stands in words anyway. All ten: leave out quietly what the text already says, say in words what is missing when the picture is the content (a map, a match screenshot). The screen reader user wants the country only in the "Country" row; "graphic, Germany flag" is noise in a heading. |
| Decided | The user chose to show the failure honestly instead of hiding it, and no script: hiding a failed picture needs one, showing it does not. The head's flag names the country ("Germany"); beside the country name the alt text stays empty, as the W3C advises for a picture whose text stands next to it ([Decorative images](https://www.w3.org/WAI/tutorials/images/decorative/)), so it is not heard twice. Every flag keeps a fixed box: the head's is now 28 × 21 instead of 28 wide and as tall as its alt text. |
| Tried | No CSS shows the alt text readably in every engine: in the 28 px box Chrome and Firefox cut "Germany" to "Ge" and Safari shows "?"; with a free width only Firefox writes "Germany", Chrome keeps its icon. Readable everywhere would need a script or a placeholder from the server. |
| For the app | Done on 2026-11-13: `.country-flag` 28 × 21 (`assets/styles/components/_images.scss`); the player's head and the player list name the country in the alt text ("Denmark"; the list shows no country name beside it), with `width="28" height="21"`; the roster keeps its empty alt text at 20 × 15 (`.country-flag--small`), as in lists beside the country name. Checked by `tests/Application/UserCountryPageTest.php` and `tests/e2e/country_flag.spec.ts` (a blocked flag keeps its size and place on the player list, a player page, and a team page). |
| Later | The panel's admins: missing files should show up in the site's own checks, not in players' reports. |
| Checks | `design/_tools/test_pages.py` (every flag has a width and a height; beside the country name the alt text is empty; in the six player heads it is the country of the "Country" row, at 28 × 21), `design/_tools/test_flags.mjs` (on the player and team pages a flag that does not load keeps its size and place, in Chromium, Firefox, and WebKit). Both were red first. |
| Agreed | By the user on 2026-11-05. |

## Invitations: anyone can be invited (2026-10-31)

Agreed with the user point by point, one question at a time: the screens for the rule in
[`docs/domain/teams.md`](../../docs/domain/teams.md) "Business rules": anyone may be invited,
also a player on another team, but accepting needs the player to be on no team; declining is
always possible.

| Point | Decision |
|---|---|
| The invited player's list | `invitations`: the website's table as it is (route `app_team_invitation_list`), not a list in the style of "Pending invitations" (the user). Team, Invited by, Sent, Expires, Actions; newest first ("Sent" for the website's "Date", and "Player" and "Sent" for "Invited user" and "Date sent" in the sent table: Daylight's words, the user, 2026-11-06). Without a team every row has Accept and Decline. |
| On a team | One info notice above the table says why there is no Accept and what to do; the rows keep Decline only. No disabled Accept: disabled buttons are faint and give no reason on touch ([GOV.UK Design System](https://design-system.service.gov.uk/components/button/#disabled-buttons)). One notice rather than a sentence per row: the reason is the same for every row, and on phones the Actions column of the scrolling table is off screen. Not a live region: it is there when the page loads. |
| The notice by role | Member (`invitations-member`): "You are on Treutel-Olson. To accept an invitation, leave the team first." Captain with members (`invitations-captain`): "… hand the captaincy to another member, then leave the team.", the link to Edit at the Captain field (`team-edit.html#captain-field`: the whole field, so the label shows above the list; the frontend review, the user 2026-11-06). A captain who may not edit the team (made captain on reactivation without that right) gets the sentence without the link, plus "Ask an admin to make another member captain." (the user, 2026-11-06; page `invitations-captain-no-edit`). The only member who may not delete or deactivate the team gets the same: the sentence without the link, plus "Ask an admin to delete the team." ("deactivate" with matches; the Symfony review, the user 2026-11-06). Captain alone (`invitations-alone`): "You are the only member of Quokka Squad. To accept an invitation, delete the team first.", or "deactivate the team" once it has matches, as the team page's head decides. Three sentences: a lone captain cannot hand over, and a new team of one that gets a real invitation is the likely case. |
| Invite to team | Also on the page of a player on another team (`player`, seen by Løkke), at the same place after "Send message". Not on one's own page or a teammate's, and only for active players, as "Send message" (the user, 2026-11-06). |
| No invitation at all | `invitations-none` (vhackett, a member): only the website's "You have no pending team invitations.", never the notice: nothing is missing that needs a reason (the user, 2026-11-06). |
| Phones | The deactivated teams' pattern (the user, 2026-11-05): the team or player is the row header; Invited by, Sent, and Expires leave below 48em; a muted line under the name carries "invited by Løkke · expires 4 Oct" (sent: "on Leffler-Stark · expires 1 Oct"); Accept stacks over Decline and stays in view. Dates never wrap, names may. The table points to the notice with `aria-describedby`. Accept is labelled "Accept the invitation from Leffler-Stark" ("to" read as if it went to the team). |
| Button size | `.btn--small` at least 44 px high everywhere (the touch target rule; the user, 2026-11-05). Accept and Decline 0.75rem apart (was 0.5rem; the designer, the user 2026-11-06). |
| The page that asks | For a player on a team (`player-invite-on-team`), the second line reads "player is on Treutel-Olson and can accept only after leaving it; once they accept, they join Leffler-Stark right away." (first "… leaving it. Then they join …"; the designer found "Then" could read as if leaving alone made player join, the user agreed on 2026-11-05) One line for members and captains: the inviter only needs to know the answer may take a while; the way out is on the invited player's own list. |
| Other open invitations | No longer end when the player joins a team (this replaces that point of 2026-10-29): with invitations to players on a team, an invitation sent a minute before joining would end and one sent a minute after would stay. The ask page's last line is "Until blinkfast answers or it expires, …" again, and the league message "blinkfast joined Treutel-Olson, so your invitation … has ended" goes; `message-invitation-ended` then showed the agreed declined case (since 2026-12-12 the expired one). Its subject says what happened (the designer; the user, 2026-11-05): "blinkfast declined your invitation to Leffler-Stark", for an expired one "Your invitation to blinkfast expired", instead of "Your invitation to blinkfast has ended". |
| The inviting side | A pending invitation to a player on another team names that team on a line of its own under the name: "on Leffler-Stark", then "invited by candido.herzog 3 days ago; expires in 4 days" on the team page, and "on Leffler-Stark" under the name in the captain's "Sent invitations (your team)". It tells the team why the answer may take a while; the team of a player is public anyway. First drawn in one line ("on Leffler-Stark; invited by …"); at 320 px it ran over seven lines and split "candido.herzog", so the user chose the line of its own after a comparison in real CSS (2026-11-05). Callsigns in the line never break. The example is Løkke, since `team-roster-17` lists Mirabelle on Treutel-Olson. |
| No pending invitation | "No pending invitations. To invite a player, open their page under Players and choose “Invite to team”." ("without a team" went; it replaces that sentence of 2026-10-28). In the app since 2026-12-10, to the viewer whose "Invite to team" invites to this team: their own team, with the right to invite (`TeamController::invitations`, `canInvite`); an admin looking at another team and a member without the right read only the first sentence. The sentence quotes the app's button (`team.action.invite`). Checks: `tests/Application/TeamInvitationsFragmentTest.php`. |
| Not taken | A sentence in each row (repeats, off screen on phones); a disabled Accept; a captain's own line on the page that asks; keeping "other invitations end on joining"; another sample callsign than "player" on the ask pages (the designer's second review; the user kept it, 2026-11-06). |
| Known gap | A page loaded while the player had no team still shows Accept after they joined a team elsewhere; the click ends on the plain "no access" page (the user: documented, no redirect). |
| For the app | The player page offers "Invite to Team" only for players without a team (`UserController::show`); the list shows Accept to everyone and Revoke in red; the team page's box and the sent table do not name the invited player's team; the list is linked from nowhere. The page that asks, the note, and the notice after sending are still to come (2026-10-29). Status on 2026-12-11: all of it is in the app. "Invite to team" also for players on another team (`UserController::canInvite`); the list `app_team_invitation_list` without buttons as "Invitations answered on the team page" decided, the team as row header with "invited by … · expires …" under it on phones, reached from the account menu; the team page's box names the invited player's team (`TeamInvitationsFragmentTest`); the page that asks with the line for a player on a team (`UserShowPageTest::testForAPlayerOnATeamItSaysTheyMustLeaveFirst`), the note, and the notice after sending. Revoke is a secondary button, not red, and only the captain or an admin sees it. |
| Reviews | Independent designer, frontend, and Symfony reviews (2026-11-05): each "approve with changes". Taken over, each agreed on its own: the line of its own above; "Sent" and "Player" as headers; the subject and the "once they accept" sentence; Accept tangerine in every row, written down as an exception in `docs/design/daylight.md`. Then drawn: the phone layout, 44 px buttons, the Captain anchor, `aria-describedby`, and the empty list. |
| Agreed | Each point by the user on 2026-10-31 and 2026-11-05/06; the pages wait for the reviewers' second look and the user's approval. |

## Message trail ends in "Message" (2026-11-06)

From the designer's second invitations review: on `message-invitation-ended` the trail ended
in the whole subject, wrapped over two lines at 320 px right above an H1 with the same text,
and a screen reader read it twice.

| Point | Decision |
|---|---|
| Message pages | `message`, `message-invitation-ended`: "Messages / Inbox / Message", the last crumb unlinked with `aria-current="page"` (the user, 2026-11-06). |
| Checked | A player panel (admin, captain on a phone, screen reader, protanomaly, deuteranomaly, new player): all for "Message". Common practice is split: [GOV.UK](https://design-system.service.gov.uk/components/breadcrumbs/) and [Carbon](https://carbondesignsystem.com/components/breadcrumb/usage/) end at the parent; [NN/g](https://www.nngroup.com/articles/breadcrumbs/), [USWDS](https://designsystem.digital.gov/components/breadcrumb/) and [Atlassian](https://atlassian.design/components/breadcrumbs/usage) show the current page; all avoid wrapping on phones. |
| Not taken | Ending every trail at the parent: a rule for every detail page, its own decision. An ellipsis: reads as hidden content. |
| Reply | Since 2026-12-13 its trail is "Messages / Inbox / Message / Reply", no longer with the whole subject: that stands right below, under "Replying to". |
| Open | "Messages" and "Inbox" both lead to `messages.html`. |

## Names are links on first mention (2026-11-06)

A callsign can read like an ordinary word ("player is on Treutel-Olson"), and the sentence
turns odd. Asked: how to show that a name stands there.

| Point | Decision |
|---|---|
| Rule | A callsign or team name in running text is a link to its page on its first mention; no link to the page itself (the user, 2026-11-06). |
| Built | Ask pages `player-invite`, `player-invite-on-team`; the notices of the `invitations-*` pages (the team stays a link when the way out has none); the body of `message-invitation-ended`. Then the rest of the site (the user, 2026-11-06): the late-entry note on `match-late`; the notice text on `team-member-removed`; every member and the invited player on `team-deactivate`, captain first; the deactivated team on `home-team-deactivated`, a link now instead of bold, since its page stays readable. |
| Left as they are | Table cells and a row's muted line (the row's name is its link); headings, subjects and notice titles (`player-invited`, `team-member-removed`); chips, breadcrumbs and pickers. Names that lead to the page itself ("Matches with player in the line-up" on the player's page). Text people write themselves: news, team descriptions, message bodies. Form hints and errors (`team-reactivate`, `team-edit-error`): a hint is read as plain text and a link leads out of a half-filled form ([GOV.UK](https://design-system.service.gov.uk/components/text-input/): no links in hint text; a player panel agreed). The footer's "Signed in as" line: its own task, see Open. |
| Checked | A player panel (admin, captain on a phone, screen reader, protanomaly, deuteranomaly, new player) and common practice agree on links. Bold is silent for screen readers ([TPGi](https://www.tpgi.com/screen-readers-support-for-text-level-html-semantics/), [WCAG H49](https://www.w3.org/WAI/WCAG22/Techniques/html/H49)) and tiring in lists of names ([player feedback](https://support.discord.com/hc/nl/community/posts/360057402292-Please-Remove-Bolded-Usernames)); quotes read as irony ([style guide](https://www.socialsecurity.gov.scot/guidance-resources/resources/style-guide/punctuation-and-formatting)). |
| Not taken | Bold, chips, quotes. |
| Headings and subjects | The name stays in the sentence ("Invite player to Leffler-Stark?"), no label: the running text right below links it, and a label reads like a form (the user, 2026-11-06). |
| Open | The footer's "Signed in as **player** · Log out": done, see "Account menu behind the avatar". The rest of the site: its own task. |

## Account menu behind the avatar (2026-11-06)

The footer's "Signed in as **player** · Log out" was the only Log out, and the phone Menu
sheet had none. Asked: where Log out goes.

| Point | Decision |
|---|---|
| Rule | The avatar opens the account menu on every width: "Signed in as player", My profile, My team (only on a team), Team invitations (always, also with none open; the user, 2026-11-06), Log out. The footer line is gone (the user, 2026-11-06). |
| Built | `account_menu()` in `build.py`; `home-account-open` shows it open. A disclosure button (`aria-expanded`, `aria-label` "player, your account", since the flex items would read "player , your account"); `menu.js` closes it on Escape, a click outside, focus leaving, and when the Menu sheet opens. From 64em the callsign ends in "…" after 8rem, so a 31-character callsign keeps the band inside 1024 px. Rows 48 px, text only. |
| Checked | Mockups A (visible "Log out" beside the callsign), C and D (the menu). Player panel (admin, captain on a phone, screen reader, protanomaly, deuteranomaly, new player): A 5, A plus a team shortcut 1, C 0. Practice favours a visible link ([NHS](https://service-manual.nhs.uk/design-system/components/header), [HMRC](https://design.tax.service.gov.uk/hmrc-design-patterns/sign-out/), [GOV.UK One Login](https://sign-in.service.gov.uk/documentation/design-recommendations/let-users-navigate-sign-out)); no study compares the two on desktop; the [Census study](https://www.census.gov/library/working-papers/2022/adrm/rsm2022-04.html) found a sub-menu fails (54 %), one menu level not. The user chose the menu for the team shortcut, the same on every width. Pattern: [disclosure navigation](https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation/), [no menu role](https://adrianroselli.com/2017/10/dont-use-aria-menu-roles-for-site-nav.html). |
| Not taken | A visible "Log out" link; Log out in the Menu sheet; `role="menu"`. |
| Open (app) | "My team" from the lazy "Your team" fragment, not a query per page. Done: the keys for its entries, and since 2026-12-12 "Log out" carries a token (`logout_path()`, `enable_csrf`), so a link on another site logs nobody out. |

## A form refused as a whole (2026-10-31)

Agreed with the user point by point, after nine players and admins and three independent reviews
(design, Symfony, frontend): when the website refuses a form for a reason no field holds, the
summary on top says why. The demo pages are `match-create-refused` and `message-compose-refused`.
New rule in `docs/design/daylight.md`: "Refused as a whole".

| Point | Decision |
|---|---|
| Problem | Two checks refuse a whole form: the one-time key that keeps a form sent twice from being stored twice (missing in a form opened before the key existed, or broken), and the check that a form comes from this website. The website answers 422 and shows the form again as typed, with a fresh key, so a second send works. But it said nothing, or on the news form "This value should not be blank.", and players could not tell whether anything was saved. |
| What | The summary on top, as for field errors: "1 problem needs your attention", then "Nothing was saved: this form had expired. Everything you entered is still here, so send the form again." No link, since no field holds the problem. The form keeps everything typed. |
| Words | One text for every form and both checks. It says the outcome first and that the typed content stays. "Expired" rather than "out of date": two players looked at the date field below it. No "Check it": four asked "check what?". "Expired" is not exact either, since no clock runs out; the user took it as the plainest word. |
| Focus | The summary has the focus (`tabindex="-1"` and `autofocus`, no script: Turbo and browsers both honour it), so a screen reader reads it at once. The alert sits on its inner part, to keep it from being read twice (to be checked with NVDA and VoiceOver in the app). The browser decides when the ring shows (`:focus-visible`): after a keyboard send and on a page loaded without scripts, not after a tap; the demo pages show it, as on a fresh load. The rule "Errors at the field" gains this case. |
| Both at once | When a field is refused too, only the field errors show, and the first one has the focus: the form sent back works on the next send, so the line would only add a step with nothing to fix. Only these two checks are left out; any other problem of the whole form keeps its own message in the summary. |
| Every form | Every form shows it the same way, the confirmation pages too (delete, leave, join, deactivate, remove a member), where only the origin check can refuse. There "Everything you entered" has nothing to point at; the user accepted that for one text. |
| Players | Saying nothing (today) 1.1, the summary as for field errors 2.8, a title naming the outcome ("The result was not saved", with the button named) 4.8, a red line above the buttons 2.3. Eight picked the outcome title, the veteran the summary. |
| Reviews | Design and frontend picked the outcome title, Symfony the summary: one title for every form, no title and button name per form, and the website's button still reads differently from the reference's. The user chose the summary and put the outcome into its line. |
| Not taken | The outcome title per form: clearest for players, but a title and a button name for each form. The red line above the buttons: off the first screen (about four screens down on phones), and the page goes back to the top after a refused send. Saying nothing: players sent again and feared a duplicate. |
| Later | "Error: " before the page title after a refused save (the screen reader and ADHD players). The summary title as a heading (`h2`), so heading navigation finds it. The summary for field errors in the app (`team-edit-error`), still a task of its own. |
| For the app | The form theme draws the summary for the form's own errors; the three templates that draw their fields one by one (match create, match edit, and message, which serves the reply too) print it at the top. The key's checks (blank, malformed, not text) and the origin check give this one text, kept in one place, so the news form's "This value should not be blank." goes; both refused at once show it once. When a field has an error, only these two are dropped from the summary, never another error of the whole form. The summary takes the focus only when no field has an error; otherwise the app's focus code keeps it on the first field with an error. Changed on 2026-12-10: the summary lists the field errors too and always has the focus (see "Team edit with an error"). |
| Agreed | By the user on 2026-10-31, point by point. |
| Checks | `design/_tools/test_pages.py` |

## Invitations answered on the team page (2026-11-06)

The user doubted that a list page is the place to answer. A player panel (three rounds) and
common practice were asked; the old league sites were read. This replaces the rows "The
invited player's list", "On a team" and "The notice by role" of "Invitations: anyone can be
invited"; the pages `invitations-member`, `-captain`, `-captain-no-edit` and `-alone` are gone,
their sentences live on in the notice.

| Point | Decision |
|---|---|
| Where to answer | On the inviting team's page; the private message links there (the user). Common practice: a link from the message to the target, a banner there ([GitHub](https://docs.github.com/en/organizations/managing-membership-in-your-organization/inviting-users-to-join-your-organization), Discord, Google Groups); the old league sites accepted from the notification or message. |
| The notice | Right under the head, only for the invited player (`team-invited`; on a team: `team-invited-on-team`): "candido.herzog invited you to this team. It expires on Fri 2 Oct.", Accept and Decline. Panel 9:0 against a row in "Pending invitations" (members only, far down). |
| Screen readers | Heading "Invitation", `id="invitation"` for the message link, nothing announced on load; buttons name the team (the user). |
| The way out | The sentences of 2026-10-31, now "To accept this invitation, leave Leffler-Stark first." with the own team by name (the designer review; the user, 2026-11-07); the link leads to the own team's page. Leaving keeps today's redirect, no way back to the invitation (the user). |
| Old link | Same place and box, heading "Invitation ended" (the designer review; the user, 2026-11-07), why it is no longer open, no buttons: expired on a date, withdrawn, declined (`team-invitation-ended`; the user). Not announced: present on load, a status role would not be read out (designer and frontend reviews; the user, 2026-11-07). |
| Asking first | Headings mirror each other: "Accept the invitation from Treutel-Olson?" / "Decline the invitation from Treutel-Olson?", buttons "Accept invitation" / "Decline invitation" (the user, 2026-11-07). Decline (the user: "like deleting or deactivating a team") and Accept (the user, against the panel's 7:2) each open their page: `team-invitation-decline`, `team-invitation-accept`. Decline is tangerine, not red. |
| The overview | `invitations` stays after the panel's protests (deleted message, several offers): a list without buttons, each team leads to its notice, an intro line "To accept or decline, open the team." (the user). No sent invitations: the team page's box has them, with Revoke (the user). |
| Reached from | A fixed entry "Team invitations" in the account menu (the user). Not built: the header's account area is redesigned in its own task; the entry goes there. |
| After Accept | Same place, green, heading "Invitation accepted", "You accepted this invitation." (`team-invitation-accepted`), no flash message on the website (the user, 2026-11-07). It names no team, so it never needs one that was deleted. |
| How long | An ended or accepted invitation shows for 30 days after its answer or expiry, then the page is quiet (the user, 2026-11-07). |
| Decline is told | The inviter gets a private message, the captain too when someone else invited (the user, 2026-11-07). It comes from the player who declined, as every notice in the app comes from the one who acted, so the inviter can answer; the decline page says "candido.herzog gets a message that you declined." Kept on 2026-12-12 (the user), when the app got messages from the league: those tell of an expired invitation, which nobody caused (`message-invitation-ended`). |
| Agreed | Each point by the user on 2026-11-06; the pages wait for the reviewers. |

## Addresses in messages are links (2026-11-07)

The invitation's private message holds the address of the team page, and messages were plain
text, so it could not be clicked. Nothing in the app or the design system covered links in
written text; only the "BZFlag forum" menu entry had the external symbol.

| Point | Decision |
|---|---|
| What becomes a link | `http(s)://` addresses in a message, written out as they are (the user). Nothing else: no `www.`, `mailto:` or `javascript:`. |
| This website | Opens here, no symbol (`message-invitation`). |
| Another site | External symbol after the address, "(external, opens in a new tab)" for screen readers, new tab with `rel="noopener noreferrer"` (`message`; the user). |
| Long addresses | Wrap anywhere, so they never widen the page at 320 px. |
| Where an address ends | Punctuation, quotes, angle brackets and direction marks end it; a closing bracket belongs to it only when it opened one, as GitHub's [extended autolinks](https://github.github.com/gfm/#extended-autolink-path-validation) (design and frontend reviews). |
| Which host is this website | Exactly its host, with `http` or `https`; `www.` is another host (the user, 2026-11-07), as is one that only starts alike (`owl-league.example.evil.test`). In the app: the host of `DEFAULT_URI`. |
| Plain text stays | Snippets in the inbox and thread (inside a link) and the quoted original under Reply (frontend review). |
| Every link to another site | Same symbol, "(external, opens in a new tab)" and a new tab, in messages as in menus: the "BZFlag forum" entry of the More panel and footer (not used by Daylight yet) follows it (the user, 2026-11-07). |

## Match list: when sorting fails (2026-11-07)

Agreed with the user point by point, reopened from the app's sorting work: a tap on a sort
heading whose list does not come (no connection, a server error). "Match list: while it sorts"
did not cover it; the app went back silently (1fce07c), and the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal loaded the sorted page
instead.

| Point | Decision |
|---|---|
| What | The headings, the arrow and the line above the list go back to the order the rows are in, and the spinner goes. Nothing is shown or said; the page stays, and another tap tries again (the user, 2026-11-07). It looks like the list before the tap (`team`), so it has no page of its own. |
| Players | Ten asked blind, three ways rated 1 to 5: back without a word 2.0, the whole sorted page 2.7, back with a quiet line "Could not sort: no connection." and "Try again" 5.0; all ten picked the line. All ten read the silent way as a missed tap and would tap again; the veteran and both admins expect "sorting is broken" reports. The whole page takes the list away, too heavy for a sort (three). |
| Common practice | No source recommends going back without a word; Turbo frames and htmx do it by default. Loading the whole page is Turbo's default for page visits, not for frames since [Turbo 7.3](https://github.com/hotwired/turbo/pull/863). Design systems put a short message where the request failed, with one way to retry: GOV.UK's search filters, [Primer](https://primer.style/product/ui-patterns/degraded-experiences/), [Carbon](https://carbondesignsystem.com/patterns/notification-pattern/); so does [NN/g](https://www.nngroup.com/articles/error-message-guidelines/). No source covers a failed sort. |
| Not taken | The quiet line with "Try again", the panel's and the sources' pick: there is no room for a button there (the user). The whole sorted page: it leaves the team page, and without a connection shows the browser's own page. |
| Oldest entry first | Its line ends "… so a match entered late shows up at the end, with the date it was played.", as on the website; the reference said "on top" for both orders by number (the user, 2026-10-31 and 2026-11-07). No page shows that order yet; `SortLineTest` checks all four lines. |
| Later | Maybe a notice window with the error message (the user, 2026-11-07). |
| For the app | Nothing: the website does this since 1fce07c. |
| Agreed | By the user on 2026-11-07. |

## Rank image written into the page (2026-11-07)

Agreed with the user, revisiting "Rank image does not load" (2026-11-05). A blocked rank
image left its place empty, which hides a failure, as the user found for flags too. The
theme has to set its colour, and there are to be no recoloured copies of the files, "even
if that means the images have to be inline" (the user).

| Point | Decision |
|---|---|
| What | Each rank image is its file's SVG written into the page, without its title. Its path takes the theme's colour (Daylight: ink), and `CanvasText` in forced colours. Nothing is loaded, so nothing can fail: blocked files change nothing. The files stay as they are. |
| Not an `<img>` | It shows the file's orange; the theme could not change it without recoloured copies (the user). |
| Not a script | Loading the files by script and writing them in: the load could fail again, there is no image without JavaScript, the images come after the page, and it is more code. It would only save the weight (the user, 2026-11-07). |
| Weight | 1.8 KB more on the heaviest page, compressed (teams, 29 rank images). |
| Title | Left out: the image is hidden from screen readers and the number beside it says it; a title would be an English tooltip and part of the row's text (frontend review; the user). |
| Looks | As with the mask; every shot compared with the build before differs only in edge smoothing at the rank images. Printing gets better: a fill prints, while a mask paints through the background (frontend review). |
| For the app | Done on 2026-11-13 with an app-owned Twig function, `rank_svg(step)` (`src/Twig/Extension/RankExtension.php`), as four independent reviews (frontend, Symfony, maintainer, bug hunter) advised over Twig `source()` (a loader path into `assets/`, no regex in Twig) and UX Icons (keeps the title; in production a missing file renders nothing, `ignore_not_found`; a dynamic name is never warmed). It takes only the steps 700 to 1900, reads the file, drops the title, and throws on a missing or broken file; read once per request, no cache. `templates/components/rating.html.twig` writes it into the span (`data-rank` stays); `assets/styles/components/_rank.scss` fills the path with `--color-rank`, `CanvasText` in forced colours, and the masks are gone. Checked by `tests/Twig/Extension/RankExtensionTest.php` (all 13 steps, refused steps, a missing file, exactly 13 safe files), `tests/Application/TeamRatingPageTest.php`, and `tests/e2e/rank_image.spec.ts` (theme fill in Daylight and Dark, blocked files change nothing, CanvasText). |
| Checks | `design/_tools/test_pages.py` `RankInlineTest`: every rank image is its file without the title, and the files hold only `svg`, `title` and `path`. `design/_tools/test_ranks.mjs`: blocked files change nothing and something is painted, the numbers stay put, the fill is the theme's ink, and `CanvasText` in forced colours; in Chromium, Firefox, and WebKit. All red first; without the forced-colours rule the last check fails in all three. |
| Agreed | By the user on 2026-11-07. |

## Team picture: the order (2026-11-07)

Agreed with the user point by point: the state "Team picture: the order" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group.
Daylight already had the proposal's order: the picture uploaded on this site, else the
initials, never the logo link (`logoUrl`). The two differed when the picture does not load:
the proposal keeps the initials behind it and a script hides the failed picture.

| Point | Decision |
|---|---|
| Does not load | The picture stands alone in its fixed 64 × 64 box, and the browser shows its own sign there (Chromium a broken picture, Firefox an empty frame, WebKit a "?"); no script, nothing hidden, nothing moves. As for flags (the user, 2026-11-07). |
| Edit page | The current picture stands alone too (`picture-field__image`, with the head's size and corners), no longer over the initials "TO", where a failed picture mixed the browser's sign with the letters (the user). Without a picture, the initials stand in, as the hint says. |
| Not taken | The proposal's initials with a script: tidy, but it hides the failure and needs JavaScript. Initials behind the picture without a script: the browser's sign lies over the letters (WebKit mixed "?" into "TO"). |
| Initials | Made from the name, no longer entered per team (the user, 2026-11-13): letters and digits count, everything else parts the words; the first letter of the first two words, or the first two letters of a single word, in capitals. Common practice for avatars. `team_initials()` in `design/_tools/build.py`; Owlbears is now "OW" (it was "OB" by hand). |
| For the app | Done on 2026-11-13: without a picture the team page shows the initials (`team-avatar`, the `team_initials` filter in `src/Twig/Extension/TeamInitialsExtension.php`, the same rule); the edit page shows the current picture alone, else the initials, with the hint, above the upload field (a form theme block for `avatar` in `templates/pages/team/edit.html.twig`). Checked by `tests/Twig/Extension/TeamInitialsExtensionTest.php`, `tests/Application/TeamPicturePageTest.php`, and `tests/e2e/team_create.spec.ts` (initials and picture 64 × 64 on both pages, a blocked picture keeps its box). |
| Checks | `design/_tools/test_pages.py` `TeamPictureTest`: no picture lies over initials, every team picture is 64 × 64 with an empty alt text, and the edit page shows the team page's picture. `design/_tools/test_team_picture.mjs`: on the team page and its edit page, a blocked picture keeps its box and the text beside it stays put, with nothing behind it; in Chromium, Firefox, and WebKit. Red first on the edit pages. |
| Agreed | By the user on 2026-11-07. |

## Player picture does not load (2026-11-11)

Agreed with the user: the state "Avatar image does not load" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group.
Daylight put the uploaded picture over the initial, as the proposal does, but without its
script; a picture that failed mixed the browser's sign with the letter (Chromium, Firefox).

| Point | Decision |
|---|---|
| What | The picture stands alone in the avatar's round box (`img.avatar.avatar--img`), with no initial behind it; without an upload, the initial. When it does not load, the browser shows its own sign there; no script, nothing moves. As for team pictures (the user, 2026-11-11). The league's owl as a message sender is drawn the same way. |
| Not taken | The proposal's initial with a script: tidy, but it hides the failure and needs JavaScript. The initial behind the picture without a script: the browser's sign lies over the letter. |
| Layout | A picture has no text baseline, so in "About the team" the captain's row is a flex block that centres; it came out 1 px lower than with the initial. Every other shot differs only inside the pictures (edge smoothing). |
| For the app | The lists show the picture alone in its box, else the initial (2026-11-13, "Players: the player's picture"). The player page shows it at the same size before the callsign (2026-11-28, "Player page: the picture at avatar size"). |
| Checks | `design/_tools/test_pages.py` `PlayerPictureTest`: no picture lies over an initial, every picture is square with an empty alt text; the picture-or-initial tests of the players list, the inbox and the edit page now look for `img.avatar`. `design/_tools/test_player_picture.mjs`: in the roster and on the edit page, a blocked picture keeps its box, the callsign beside it stays put, and nothing stands behind it; in Chromium, Firefox, and WebKit. Red first. |
| Agreed | By the user on 2026-11-11. |

## A picture from another website in a description (2026-11-11)

Agreed with the user: the state "A picture from another website in a description" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group.
Daylight already has the proposal's preview: on the edit page it names such a picture
instead of showing it ("Picture not shown: …"), and saving removes it (`team-edit`).

| Point | Decision |
|---|---|
| Older descriptions | One saved before that rule may still hold such a picture. The page allows pictures from this website only, so the browser blocks it and shows its own sign with the alt text (Chromium a broken picture and "Our crest", Firefox and WebKit the words), as for any picture that does not load. Nothing of the site's own; the picture goes with the next save (the user, 2026-11-11). |
| Not taken | Cleaning every saved description at once: it changes teams' texts without their saving. Naming it on the team page as the preview does: more code where the browser already says it. |
| For the app | The CSP already allows only `'self'` and `data:` for pictures (`config/packages/nelmio_security.yaml`). The sanitizer now removes every picture (2026-11-26, "Descriptions: no pictures"). The preview's note since 2026-12-11 (`DroppedPictureFinder`): every picture by its alt text and website, also one from this website, as saving removes it too. Checks: `TeamDescriptionPreviewTest`, `TeamDescriptionRendererTest`. |
| Checks | None new: `TeamEditTest` already checks the preview's note; the team page has no such picture in its example data. |
| Agreed | By the user on 2026-11-11. |

## Icons (2026-11-11)

Agreed with the user: the state "Icons" of the
[`daylight-data-2`](../proposals/daylight-data-2/README.md) proposal's "Missing assets" group,
the last of it. Daylight already does what the proposal says.

| Point | Decision |
|---|---|
| What | Icons are Lucide SVG written into the page (`icon()` in `design/_tools/build.py`), so they cannot fail on their own; screen readers do not hear them (`aria-hidden`). Of 693 links and buttons with an icon, only two kinds have no visible word, both agreed before and named: the × on a chip ("Remove vhackett") and the envelope in the header band ("Messages", "Messages, 2 unread"; "No number at the envelope", 2026-10-29). |
| Adopted | One sentence in "Symbols sparingly" and a check that keeps it so; no page changes (the user, 2026-11-11). |
| For the app | UX Icons writes Lucide icons into the page the same way. |
| Checks | `design/_tools/test_pages.py` `IconTest`: every SVG is hidden from screen readers, no icon is a file, and every link or button with an icon has a visible word except the two named ones. It passed at once, as it guards what already holds; with `aria-hidden` taken out of `icon()` and the chips' "Remove" labels taken away it failed. |
| Agreed | By the user on 2026-11-11. |

## Messages: unread as in the app (2026-11-12)

The user found the app's marking of unread messages better than the reference's. This time
the app is the model: the inbox (`messages`) takes it over, compared in the mockup
[`messages-unread`](../proposals/messages-unread/index.html) (A the reference before, B a
bar added, C the bar with "New" at the end, D as the app) and on an iPhone 15 Pro side by
side ([`reference-vs-app-iphone15pro.png`](../proposals/messages-unread/reference-vs-app-iphone15pro.png)).

| Point | Decision |
|---|---|
| What | D, as the app: an unread row has a 4 px ultramarine bar at its start, the tint `#eef1fb` (the app's `--color-surface-variant`, token `--c-unread-row`), a bold subject, and the tangerine "New" at the end of the subject line. Screen readers still hear "Unread:" before the subject (the user, 2026-11-12). |
| Bold | Only unread subjects are bold, as the reference had it; the app makes every subject bold. So unread keeps a sign that needs no colour (WCAG 1.4.1; the user, 2026-11-12). |
| Panel | Eight roles (admin, captain on a phone, screen reader, protanomaly, deuteranomaly, new player, designer, frontend): A 4.4, B 3.8, C 3.1, D 3.0. The screen reader user rated all four alike (bar and tint are silent); protanomaly and deuteranomaly read "New" at the end later when scanning the left edge. |
| Common practice | Unread is mostly a bold subject, often with a dot in a left gutter ([Apple Mail](https://support.apple.com/guide/mail/mark-messages-as-read-or-unread-mail0025/11.0/mac/10.13), [Outlook icons](https://services.dartmouth.edu/TDClient/1806/Portal/KB/Article/64577/Outlook-Icons), [Thunderbird bug 1852957](https://bugzilla.mozilla.org/show_bug.cgi?id=1852957)). A left bar for unread only in Outlook 2016; in [Carbon](https://carbondesignsystem.com/components/UI-shell-left-panel/style/) and [USWDS](https://designsystem.digital.gov/components/side-navigation/) it marks the current item. No source tints unread rows. |
| Against the rules before | "Tints only for status" (unread added as a third case), the picker's highlighted row (sky with an ultramarine bar: alike on purpose, lighter tint), and the tangerine "Your team" bar (ultramarine is unread, tangerine is your team). `docs/design/daylight.md` says so in "Inbox". |
| Edges | Tint and bar reach the list's edges, the bar at its left side; read rows keep their inset separators (the user, 2026-11-12, after seeing them inset). |
| Forced colours | The bar is a border, not a shadow, so it stays. |
| For the app | Only unread subjects bold: done in `assets/styles/components/_messages.scss` (2026-11-12, every theme; read 400, unread 700; the reference took the 700 from the app, the user, 2026-11-12), checked by `tests/e2e/messages.spec.ts`. Found while comparing: the inbox was sorted by the message's number, not its date (20 Feb, 1 Nov, 10 Jul, … with the demo data's random dates); since 2026-11-12 every folder goes by date, newest first (`MessageRecipientRepository::findByUserAndFolderNewestFirst`, checked by `tests/Repository/MessageRecipientRepositoryTest.php`). |
| Checks | `design/_tools/test_pages.py` `MessagesUnreadTest` ("Unread:" first, "New" last and hidden from screen readers, nothing on read rows) and `design/_tools/test_messages_unread.mjs` (at 393 and 1280 px bar, tint, weight (unread 700, read 400), "New" at the line's end, tint and bar at the list's edges, avatars in one line; forced colours keep the bar). Both failed before the change. |
| Agreed | By the user on 2026-11-12. |

## Header unread count: loaded and refreshed (2026-11-12)

The header's envelope gets its unread count in the app. The user chose to load it in the
browser now rather than with the page, as the caching work will need it, and because the
count should also refresh after a few minutes.

How it loads and when it asks was changed on 2026-12-16, see "Header unread count:
remembered between pages"; the failure, the screen reader, and the place rows still hold.

| Point | Decision |
|---|---|
| Page | Carries the envelope without a number and the name "Messages", the same for every signed-in player; so does a browser without JavaScript. |
| Loading | A Turbo frame of its own (`app_message_inbox_link`, `Cache-Control: private, no-store`) answers with the envelope and the count: nothing at 0, the number from 1, "99+" from 100 with the exact count in the name. |
| Refresh | Every 5 minutes, only while the tab is visible; a tab shown again loads at once when its last check is 5 minutes old or more (the user, 2026-11-12). Weighed: 2 minutes, 60 seconds, hidden tabs too. |
| Failure | Any load that fails, the first or a later one, shows the grey "?" with "Messages, could not check for new ones"; the next success brings the count back; no "Try again" (the user, 2026-11-12). Not taken: keeping the last count, as a stale number can be wrong unnoticed. |
| Screen readers | A new count is not announced; the link's name carries it (the user, 2026-11-12). Not taken: a polite "1 new message" when it rises. |
| Where | On every width and in every theme, beside the account; the menu has no entry for the messages (the user, 2026-12-12; before, only Daylight below `lg` showed it and the menu said "PM"). See "The envelope is the way to the messages". |
| For the app | Done on 2026-11-12: `templates/components/inbox_link.html.twig`, `templates/pages/message/_inbox_link_frame.html.twig`, `assets/controllers/inbox_count_controller.js`, `MessageController::inboxLink`. Checked by `tests/Application/HeaderInboxLinkTest.php` and `tests/e2e/header_inbox.spec.ts` (count, "?" on a 500 and on a network failure, refresh after 5 minutes, "?" and back, hidden tab). |
| Agreed | By the user on 2026-11-12. |

## A button while its form is on its way (2026-11-14)

Agreed with the user point by point, as step 5 of the plan against double clicks: what a
button says and does between the press and the next page. The demo pages are
`team-deactivate-sending`, `team-deactivate-waiting`, `team-deactivate-no-answer`,
`message-compose-sending` and `message-compose-offline`; every other submit button in the
reference carries the same markup at rest. New rule in `docs/design/daylight.md`: "A button
while its form is on its way".

| Point | Decision |
|---|---|
| Problem | The website keeps a pressed button locked until the next page is on screen (since 2026-11-07), but the browser greys it out and takes the focus away, and on a slow phone nothing says that anything happens; players press again "after a second of silence". |
| The word | For everyone: the button says what is happening ("Deactivating…", "Sending…"); a spinner before the word only when motion is allowed (the user, 2026-10-29, after three players with reduced motion all chose the word over a still sign, a slower spinner, pulsing or nothing). |
| When | Half a second after the press; the lock holds from the press (the user, 2026-11-14). Players 5 to 4 for half a second over "at once", none for one second; the frontend and Symfony reviewers for half a second (no flicker on fast answers, as early as Turbo's bar today), the designer for "at once" (a lock without a sign). |
| Look | The button keeps its colour and stays focusable (`aria-disabled`), `cursor: progress`, no hover. Not taken: grey as before, which says "not available" rather than "on its way" and drops the red of a delete (all three reviewers; players 6 to 2, the two with a tremor and with deuteranomaly liked grey as a clear "locked"). |
| Width | Label and busy word share one cell, so the button has the width of the longer and never jumps; "Send" is as wide as "Sending…" at rest (players 4.8 of 5, two of eight noticed). With reduced motion the button is narrower, as the spinner takes no room. |
| Screen readers | The name stays the label; the label is hidden with opacity, not visibility, so it keeps the name. A polite status line says the busy word once, with the visible word (the user, 2026-11-14; designer, frontend reviewer and the NVDA player). Not taken: the name changing with the word (Symfony reviewer), as some screen readers re-read a focused button or say nothing. |
| Long wait | After 8 seconds a muted line, `role="status"`: "Still waiting for the website’s answer…" (players 4.4 of 5). |
| Failure | No answer after 30 seconds, or no connection: the button is free again, and an alert line (`role="alert"`, the user, 2026-11-14: a player who waited should hear it at once) with the amber warning symbol, as the other offline notices. Texts agreed by the user on 2026-11-14: "No answer from the website. It may still have worked, so check before you try again." and "No connection, so this may not have gone through. Try again once you are back online." (replaced on 2026-11-27 by the first, see "A failed send says no more than it knows"); "Everything you entered is still here." only on forms with fields. Not "send it again" (wrong on Deactivate and Save), not "Not sent" (a connection can break after the website got the form), not "reload the page" (it shows an error page after a delete). |
| Lines | Both lines are in the page from the start and empty, so screen readers hear what is written into them; empty, they take no room. The focus stays on the button. |
| Cancel | Stays a link; it leaves the page and cannot stop what was sent (two players asked). |
| Forced colours | The spinner keeps a visible turning arc (GrayText track, ButtonText arc). |
| Sources | [GOV.UK button: stop users sending information twice](https://design-system.service.gov.uk/components/button/#stop-users-from-accidentally-sending-information-more-than-once); [Adrian Roselli: don't disable form controls](https://adrianroselli.com/2024/02/dont-disable-form-controls.html); React Spectrum's pending button (stays focusable, announced, shown after a delay); [NN/g: response times](https://www.nngroup.com/articles/response-times-3-important-limits/). |
| Reviews | Designer, Symfony and frontend reviewers each approved with changes, all taken; nine players asked. |
| Checks | `design/_tools/test_pages.py` `SubmitButtonTest` (every submit button with label and busy word in one cell, hidden from screen readers; two empty lines per form) and `BusyStatesTest` (the five states). |
| For the app | Done on 2026-11-14: `templates/components/submit_button.html.twig` for every submit button, the `common.busy.*` words and `common.submit.*` texts, `assets/submitting.js` (`aria-disabled`, the page-wide lock, the word at half a second, the 8 and 30 second lines, the offline line, Turbo's bar hidden), `assets/styles/components/_send-lines.scss`. Checked by `tests/e2e/busy_button.spec.ts` (three engines) and `tests/Twig/SubmitButtonTemplateTest.php`. |
| Agreed | By the user on 2026-11-14. |

## Invitations: while the invitation is on its way (2026-11-14)

Agreed with the user point by point, as part of step 6 of the plan against double clicks
(success notices). The invitation is made in the background (the user kept it so on
2026-11-14), so the agreed notice after sending (`player-invited`) can only show once it
exists. The demo pages are `player-inviting`, `player-invite-late` and `player-invite-refused`.
The rule is in `docs/design/daylight.md`, "Invitations".

| Point | Decision |
|---|---|
| Problem | Back on the player's page, the invitation usually does not exist yet; the green notice needs its expiry date and its message. With nothing shown, players press "Invite to team" again or reload. |
| The way | A notice that checks by itself and turns into the green one, announced once (the user chose it, with its late state). Players: checks by itself 4.1 of 5, eight of nine picked it; "Check again" by hand 3.4 (one); nothing 2.0. All three reviewers approved it with changes. |
| On its way | Sky, "Sending the invitation to blinkfast for Leffler-Stark…", "This usually takes under a minute. This notice changes once it is sent." The message is named in the green notice only (designer). |
| Spinner | In the icon's place when motion is allowed, the send icon with reduced motion, never both (the user; designer: two symbols broke the heading's line). Every spinner keeps a turning arc in forced colours (frontend). |
| Late | After 2 minutes, amber: "The invitation has not gone out yet", "It is taking longer than usual and may still go out. We keep checking; you can also check again yourself.", "Check again". It keeps checking every 30 seconds up to 15 minutes (the user, after the designer; the frontend reviewer had asked for by hand only). A status, not an alert: nothing failed yet. |
| While it checks | A press on "Check again" says "Checking…" on the button, at once and until the answer is there, for a second at least when nothing changed (the user, 2027-01-01): an answer that changes nothing is not drawn again, so nothing else shows that the press arrived. Not half a second later, as on a form's button, where a new page follows. Screen readers hear it after each press, outside the notice. The button is not locked: a second press only asks again. |
| Refused | Red, as an error: "The invitation could not be sent" and the reason: "Leffler-Stark was deactivated, so it cannot invite players.", "blinkfast’s account is no longer active.", "You are no longer on Leffler-Stark.", "You may no longer invite players to Leffler-Stark." (the user). Not amber: it would look like "late". If the player joined the team meanwhile, nothing shows. |
| A teammate invited first | The same green "blinkfast was invited to Leffler-Stark", but nothing went out from you: "Mirabelle invited blinkfast earlier. The invitation expires on …; until then your team sees it under Pending invitations.", with no message link (`player-invited-by-teammate`; the user, 2026-11-26). A declined or withdrawn invitation since the press shows nothing. |
| Invite button | Hidden while any of these notices shows (the user; designer, and five of nine players read it as "my press did not count"). The Symfony reviewer would have kept it, as a second press ends quietly. |
| Screen readers | One status under the breadcrumb; only a change of state is announced (all three reviewers), so a player hears at most on its way, late, and sent or refused, and "Checking…" after a press of their own. On its way, late and sent are polite; the refusal is an alert and interrupts, as when a press gives up (the user, 2026-11-14; reviewer's suggestion). |
| Colour vision | Under protanomaly and deuteranomaly amber, green and the tangerine button come out close; heading and icon (send, triangle, check, circle) carry each state. |
| Sources | [NN/g: response time limits](https://www.nngroup.com/articles/response-times-3-important-limits/) (an indicator beyond about 10 seconds); [WCAG 2.2, 4.1.3 Status Messages](https://www.w3.org/WAI/WCAG22/Understanding/status-messages.html). |
| Reviews | Designer, Symfony and frontend reviewers each approved with changes; nine players asked, among them one with protanomaly, one with deuteranomaly, a blind NVDA user and one with reduced motion. |
| Checks | `design/_tools/test_pages.py` `PlayerInviteOnItsWayTest` (the three notices, the spinner and still icon, forced colours, the order, no Invite). |
| For the app | Done on 2026-11-26: a signed hint in the redirect after Invite, the frame `invitation-sending` loads `UserController::invitationNotice` (private, `no-store`, state from the database), `TeamInvitationGuard` shared with the worker, `templates/pages/user/_invitation_notice.html.twig`, `assets/controllers/invitation_notice_controller.js`, `_alerts.scss`. Checked by `tests/Application/PlayerInvitationNoticeTest.php`, `tests/Service/TeamInvitationGuardTest.php`, `tests/e2e/player_invitation_notice.spec.ts` and `tests/e2e/team_create.spec.ts`. |
| Agreed | By the user on 2026-11-14. |

## Matches: a notice after deleting a match (2026-11-26)

Agreed with the user point by point, as part of step 6 of the plan against double clicks
(success notices). After deleting a match on the website's "are you sure" page, the admin
lands on the match list as today, now with a notice. The demo pages are
`matches-match-deleted` (the rated match #20) and `matches-match-deleted-unrated` (the fun
match #17). The rule is in `docs/design/daylight.md`, "Match list".

| Point | Decision |
|---|---|
| What | Under the page head, a success notice (a status for screen readers): "Match #20 was deleted", "It was played on Sat 26 Sep, 19:30 UTC. The ratings of all later matches were recalculated." The match is gone from the list. |
| Who and how long | Only the admin who deleted it, for 15 minutes. Nothing in the database records a deletion, so the redirect carries what the notice needs (the user, 2026-11-26). |
| Wording | The match by number and by its time, in the list's form ("Sat 26 Sep, 19:30 UTC", localized in the browser), on one line; on phones "It was played on" may stand alone on the first line. The ratings sentence only for a rated match (official, exactly two teams), as only then are later ratings recalculated. "From that match on" was vague when heard (two players), so "all later matches" (the user). No teams, no score, no undo (the user). |
| Not here | The "are you sure" page itself: its own entry, "Matches: the page that asks before deleting (2026-12-14)". The app's "Enter a match" button on the list, which the reference does not show yet; the notice goes before it. A record of deletions (asked by the referee). |
| Colour vision | Under protanomaly and deuteranomaly the green turns beige-grey; the check icon and the title carry it. |
| Sources | [WCAG 2.2, 4.1.3 Status Messages](https://www.w3.org/WAI/WCAG22/Understanding/status-messages.html). |
| Reviews | Designer, Symfony and frontend reviewers each approved with changes; six players asked (an admin, a referee, a captain, a screen reader user, one with protanomaly, one with deuteranomaly), 4.5 of 5, none blocking. |
| For the app | Done on 2026-11-26: a signed hint in the redirect after Delete (`_hash`, `at`, `by`, `deleted`, `played`, `rated`), read before the match is removed; "rated" from `MatchRatingService::rates()`, the replay's own rule. The frame `match-deleted` (`role="status"`) under the lede, also when no match is left, loads `MatchController::deletedNotice` (private, `no-store`, the id as a number); `templates/pages/match/_deleted_notice.html.twig` (`data-turbo-temporary`, so Back does not tell it again). The page links leave the hint behind. Checked by `tests/Application/MatchDeletedNoticeTest.php`, `MatchListPageTest`, `tests/Service/MatchRatingServiceTest.php` and `tests/e2e/match_create.spec.ts`. |
| Checks | `design/_tools/test_pages.py` `MatchDeletedTest` (place, words with and without ratings, the time, no links, the match gone, no notice without a deletion). Red first. |
| Agreed | By the user on 2026-11-26. |

## Descriptions: no pictures (2026-11-26)

Agreed with the user, while bringing "A picture from another website in a description" into
the app: a team description shows no pictures at all, from this website or another.

| Point | Decision |
|---|---|
| Why | Simplest: the sanitizer drops every picture by its settings alone, no code of the site's own. Keeping only this website's pictures left an empty `<img>` behind: the sanitizer drops the address, not the element, and Chromium and WebKit then still show a broken picture. Only the team picture is uploaded anyway, and the preview already points to it. |
| What | The preview's note says "Pictures are removed when you save; upload the team picture above instead." (was "Pictures from other websites are removed …"). `docs/design/daylight.md` "Pictures from other sites" says so. |
| For the app | Done: `app.team_description` drops `img` (`config/packages/framework.yaml`). The team's entity listener now gets that sanitizer by name; it had been given the default one. Checks: `tests/EntityListener/TeamDescriptionPictureTest.php`, `TeamFormPageTest`. The hint under the description no longer offers pictures (2026-11-28): it is the reference's, "Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, ### headings, > quotes, links.", on creating and on editing a team (was "…, blockquotes, and images."). Reviewers and players chose it 7 of 10 over the old text without "images" and over a note pointing to the picture field; the captain wanted "Pictures are removed when you save." added, which the preview's note will say. Checks: `tests/Form/Type/TeamDescriptionHintTest.php`. The preview and its note since 2026-12-11; "# headings" since 2026-12-26. |
| Checks | `design/_tools/test_pages.py` `TeamEditTest` (the note's words). Red first. |
| Agreed | By the user on 2026-11-26. |

## Lazy parts: only what the page knows (2026-11-27)

Agreed with the user point by point, while bringing the loading and failed lines of "Your team",
the page head buttons and the pending invitations into the app: every line says only what the
page knows. Each doubt went to independent reviewers (accessibility, web platform, UX writing)
and seven players (a captain, a member on a weak phone connection, a new player, an admin, a
screen reader user, one with protanomaly, one with deuteranomaly), all given the rule in the
user's words.

| Point | Decision |
|---|---|
| No reason | One line for every failed load: "Could not load your team.", "Could not load what you can do here.", "Could not load the invitations.", with "Try again". No "No connection.": Turbo reports a failed request alike when the server is out of reach, and the browser's own offline flag can be wrong too (WHATWG: "inherently unreliable"). Gone with it: "will load when you are back online" (nothing loads by itself), "Your team's page has the same numbers.", "The page itself is complete.", "The rest of the page still works." The web platform review chose this, the writer and the players (before they had the rule) "no connection" only when the browser reports offline; the user chose the line alone. |
| Loading | "Loading…" alone: "your team" is untrue for a player without one, "the invitations" assumes some, and the heading names the part. It shows only while Turbo marks the frame busy. The page head shows nothing on its first load (as decided on 2026-10-29) and "Loading…" only after "Try again", where an empty head would read as "no rights" (players 33 of 35, the writer and accessibility: the same). |
| Nothing came | A request that ends with nothing to show (an empty or non-HTML answer: Turbo fires no event) gets the failed line too, never an endless "Loading…" or an empty box that reads as "no team" or "no invitations" (players 31 of 35; accessibility and web platform: the same). No timeout: after 20 seconds the answer may still come. |
| Screen readers | No live region on the first load. After "Try again" the focus goes to the part's heading (the team name in the head: the accessibility review and the screen reader user, so focus never lands on Leave), and a failed retry is said once, "Still could not load your team.", in a status line outside the frame (WCAG 4.1.3: the result of a press). A success says nothing: the content after the heading is the answer. Each "Try again" is named for its part, "Try again: your team" (WCAG 2.4.6, 2.5.3). |
| Invitations | Only the viewers the actions frame says may see them (`data-team-can-view-invitations`) see their failed line; when both failed, the box stays away, as the page then knows nothing. |
| Without JavaScript | "This part needs JavaScript." (was "Your team's numbers load with JavaScript.", untrue without a team) with the link as before; the head: "Without JavaScript, this page cannot show what you can do here." (was a list of rights the viewer may not have, and "need JavaScript", untrue for actions that work at their own addresses). |
| Later | "Online now" keeps "Could not load who is online: no connection." in the reference (2026-10-30); to be brought in line with this point when it loads in the browser. After a session ended, "Try again" cannot help; a sign-in line is not decided. A run with NVDA, JAWS and VoiceOver that the retry is said once. |
| For the app | Done (2026-11-27): `assets/controllers/live_frame_controller.js` (one failed template, the busy guard, focus and the status line), `templates/components/live_part_states.html.twig` and `live_part_loading.html.twig`, `assets/styles/components/_live-parts.scss` (the amber boxes are gone), `team_viewer_controller.js` and `TeamController::actions` for the invitations. Checks: `tests/Application/LazyPartStatesTest.php`, `tests/e2e/lazy_parts.spec.ts` (three engines). |
| Checks | `design/_tools/test_pages.py` `HomeLoadingTest`, `HomeFailedTest`, `TeamActionsFailedTest`, `TeamInvitationsFailedTest` (the words and the names of "Try again"). Red first. |
| Agreed | By the user on 2026-11-27. |

## A failed send says no more than it knows (2026-11-27)

Agreed with the user, as a follow-up of "Lazy parts: only what the page knows": when a
form's request fails, the alert under its buttons no longer claims "No connection".

| Point | Decision |
|---|---|
| What | A failed request gets the line of a missing answer, agreed on 2026-11-14: "No answer from the website. It may still have worked, so check before you try again." (with "Everything you entered is still here." on forms with fields), the amber symbol and `role="alert"` as before. |
| Why | Turbo reports a failed request alike without a connection, when the website is out of reach, and when the connection broke after the form arrived. "No connection, so this may not have gone through. Try again once you are back online." named a reason the page does not know and assumed the viewer was offline. The line of a missing answer holds in every case, and its next step, to check first, is right after a delete or a save too. |
| Kept | The alert, the symbol and the focus on the button: here a player's own action failed, unlike a part that loads by itself. The demo page `message-compose-offline` stays as the case of a lost connection, with the same line. |
| For the app | Done (2026-11-27): `assets/submitting.js` shows the no-answer line on `turbo:submit-end` with an error; `data-offline` and `common.submit.offline` are gone. Checks: `tests/e2e/busy_button.spec.ts` (three engines), `tests/Twig/SubmitButtonTemplateTest.php`. |
| Checks | `design/_tools/test_pages.py` `BusyStatesTest` (the offline page shows the no-answer line). Red first. |
| Agreed | By the user on 2026-11-27. |

## Player page: the picture at avatar size (2026-11-28)

Agreed with the user: the player page shows the uploaded picture as the lists do, in the
round avatar before the callsign; without an upload, the initial. Until now the reference
showed none there and the app showed it up to 200 px wide among the facts. Compared in four
mockups (none, large among the facts, 36 px before the callsign, 64 px in the head) and put
to independent reviewers and players, among them one with protanomaly and one with
deuteranomaly: 7 for 36 px, 2 for 64 px (the new player and the captain).

| Point | Decision |
|---|---|
| What | `img.avatar.avatar--img` (36 px, empty alt text) or the initial first in the `h1` of the player page, the callsign and the flag after it; `.card__title` already lays them out in a row. The rule in `docs/design/daylight.md` "Player pictures" says so. |
| Why | One size everywhere, as the rule asks, with the component the lists already use; the callsign beside it names the player. A picture large among the facts pushed the facts down on a phone. |
| Not taken | 64 px in the head, as the team page shows its picture. Common practice leans that way: a profile's head often shows the picture larger than lists do ([a forum's avatar sizes](https://meta.discourse.org/t/avatar-size-and-shape/106124), [a design system's avatar sizes](https://design.gitlab.com/components/avatar)). But it needs a size and a layout of its own, and the rule asks for one size. |
| For the app | Done (2026-11-28): `templates/pages/user/show.html.twig` takes `components/avatar.html.twig` into the `h1`; the picture among the facts (up to 200 px, alt text "… avatar") and its rule `.avatar-img` are gone. Checks: `tests/Application/PlayerPicturePageTest.php` (the picture first in the head, else the initial; the picture only once on the page). |
| Checks | `design/_tools/test_pages.py` `PlayerPictureTest` (the picture first in the head of `player` and `player-many-matches`, the initial on `player-new`); `PlayerNewTest` now reads the title as heard, without the hidden initial. Red first. |
| Agreed | By the user on 2026-11-28. |

## News: no pictures (2026-11-28)

Agreed with the user, as for descriptions ("Descriptions: no pictures", 2026-11-26): a news
entry shows no pictures, from this website or another. Compared in three mockups (none;
this website's pictures shown and another site's blocked by the browser, as the app did;
this website's pictures shown and another site's removed on save) and put to independent
reviewers and players, among them one with protanomaly and one with deuteranomaly: 11 for
none, 1 for keeping this website's pictures (the captain).

| Point | Decision |
|---|---|
| Why | Simplest, and the same as descriptions: the sanitizer drops every picture by its settings alone. News has no upload, so a picture could only come from another site, which `img-src 'self'` blocks anyway, or be written into the text as `data:`. Not known: whether the league's news use pictures today; the demo data has none. |
| What | No page of the reference changes: it shows no news form, and its news have no pictures. `docs/design/daylight.md` "Pictures from other sites" says so. |
| Kept | `data:` in the CSP's `img-src`: the style sheets draw with it. The home page keeps `img { max-width: 100% }` for entries saved before, which show their pictures until saved again. |
| For the app | Done (2026-11-28): `app.news_content` drops `img` and no longer allows media schemes (`config/packages/framework.yaml`); the hint under the text (`NewsEditType`) says "Markdown formatting is supported: **bold**, *italic*, lists, headings, and links." (was "…, links, and images. Describe every image …"). Checks: `tests/EntityListener/NewsPictureTest.php` (six ways to write a picture; text and links stay), `tests/Form/Type/NewsEditTypeTest.php`. Red first. |
| Checks | None in the reference: no page shows a picture in news. |
| Agreed | By the user on 2026-11-28. |

## Messages: nothing past the card at 320 px (2026-11-28)

Found while checking the fallback font on an iPhone ("Web fonts blocked", 2026-11-28): on
`message-invitation` at 320 px the message's head, the From/To/Sent box, the text and the
buttons reached 12 px past the message card, with the web font too. The sender's chip
"candido.herzog" has no place to break, so it held the column at 279 px where the card has
248 px inside. No other page did this. Compared in two mockups: A, callsigns in the chips
break at their seams as in the roster; B, on the smallest phones the label stands above the
value. B keeps the name whole but still runs out with a long callsign.

| Point | Decision |
|---|---|
| What | A: the callsigns in a message's chips (sender and players addressed) break at their seams with `callsign()`, as the roster does since 2026-10-31; `.recipient` gets `overflow-wrap: anywhere` for a piece that does not fit. A team's chip is unchanged. The first guess, the long address in the text, was wrong: it breaks at its "-" and "/" already. |
| For the app | Nothing to change: the message page keeps everything inside its card at 320 px, with a sender "xX_ThunderPyramidTeleporter_Xx" put in by hand too. `tests/e2e/min_width.spec.ts` checks the page as a whole. |
| Checks | `design/_tools/test_cards.mjs` (at 320 and 375 px nothing reaches past its card, except inside a box that scrolls or clips), `design/_tools/test_pages.py` `CallsignTest` (every player's chip in a message has its seams). Red first. |
| Agreed | By the user on 2026-11-28. |


## Match form in the app (2026-12-12)

The page `match-create` is the model; the website still had one card with a list of fields.

| Point | Decision |
|---|---|
| For the app | Entering and editing a match have a breadcrumb, the heading on the page, and the sections When, Type (two cards), Team 1 and Team 2, with team and score side by side (`templates/pages/match/_form.html.twig`, `_side.html.twig`). The button says "Save result". The CSS class of a form in sections is `.sectioned-form` (before: `.team-form`). |
| Players | The player search instead of a list of the whole league (`PlayerAutocompleteType`, `PlayerAutocompleter`): the members of the side's team first, then "Other players"; an empty field shows the members alone, and another team brings its own. A player who left since stays on the matches they played, but cannot be added. |
| Colours | Five choices with their dots (`TeamColorType`). A match saved earlier with another word keeps it as a sixth. Once one is chosen, only another one can be chosen, as on the reference: "not recorded" is not offered. |
| Duration | 15, 20, 30, and 45 minutes as on the reference, and the match's own length. Before, editing a match of 48 minutes saved 15, and the ratings with it. |
| More teams | "Add" and "Remove" show only once the league allows more than two teams (`MatchEditType::MAX_TEAMS`). Replaced on 2026-12-15 by "Matches: more than two teams in the form". |
| Checks | `MatchFormSectionsTest`, `PickerAutocompleteTest`, `match_create.spec.ts`, `match_players.spec.ts`, `form_errors.spec.ts`. |

## Messages in the app (2026-12-12)

The pages `messages`, `message`, `message-compose` and `message-reply` are the model.

| Point | Decision |
|---|---|
| For the app | The inbox is called "Messages" and has the folder tabs of the team list (`.folder-tabs`; before: `.message-folders`), with the unread count on Inbox. The list is one surface with rows: sender and "2 h ago", "to team …", subject with "New", and how the text begins on one line (`MessageViewData::snippet()`). A message stands on a card as wide as its text, with From, To and Sent in a box, players and teams as chips that lead to their pages, and "Messages / Inbox / Message" above it. New message and Reply have their heading on the page and the form in one section. |
| Themes | The tabs, their counts and the line under them have inks of their own now; on four themes (42, 6x7, cream, skyblue) the team list's were too faint. Tokens `--folder-tab-count-color`, `--folder-tab-current-color` and `--tab-lede-color` (before: `--folder-link-color`, `--folder-link-active-color`, `--folder-link-hover-color`). |
| Reply | "Reply" writes to the sender only, "Reply to all" to everyone in the conversation (the user, 2026-12-12; before, Reply addressed everyone). "Reply to all" shows only when someone else took part; a reply to one's own message goes to everyone it was sent to. |
| Conversation | "Earlier in this conversation" under a message lists the messages it answers, newest first (up to 20), in the rows of the inbox; only those the viewer has a copy of, so nobody sees a message that was not sent to them (`MessageService::earlierMessages()`). |
| Trail | Since 2026-12-13 a message, its reply and its delete page share one trail through the folder the message lies in (`templates/pages/message/_trail.html.twig`): "Messages / Sent / Message / Reply". Before, a reply linked the subject and left out the folder. Check: `MessageCreatePageTest`. |
| Checks | `MessageListPageTest`, `MessageShowPageTest`, `MessageCreatePageTest`, `messages.spec.ts`, `theme_contrast.spec.ts` (team list added). |

## News in the app (2026-12-12)

| Point | Decision |
|---|---|
| For the app | The news list shows each entry as the page `news`: the title, "10 Dec · by League Council" under it (without an author the date alone), then the text at most 65 characters wide; before, a card with a head and a foot "Posted by … on …". A single entry looks the same with its full date. An author's own headings stand below the title (`headings_below`, as on the home page). |
| Not taken | The line "Announcements from the league council.": the website does not know who writes a league's news. |
| Checks | `NewsListPageTest`, `NewsPageTest`, `news_list.spec.ts`. |

## Small forms and confirmation pages in the app (2026-12-12)

The pages `team-edit` and `team-deactivate` are the model.

| Point | Decision |
|---|---|
| For the app | Add and edit news, add and edit a server, and every page that asks first (delete a news entry, server, match, message, player or team; join, leave, remove a member) have the trail, the heading on the page, and the form on one surface; before, a card with a title bar, and partly a card in a card. What it is about (the team's table, the message, the entry) stands above the box with the question; a match, being long, below it (since 2026-12-14 the match stands above, as one row group: "Matches: the page that asks before deleting"). |
| Shared | `components/confirm_form.html.twig` draws the box, `pages/team/_confirm_table.html.twig` the team's table, `.confirm` the column (before: `.deactivate`). |
| Join | Its button is the main action in tangerine; before, green. |
| Cancel | On edit and delete news it leads back to the entry; before, to the list. |
| Invite | Since 2026-12-16 the invite page stands in the `.confirm` column too; before, its box ran the full 1216 px. Check: `TeamInvitationActionPageTest`. |
| Found on the way | Only spaces in a news title or text, or in a server's name, owner or host, and a missing or negative port ended in a server error; now the message stands at the field. |
| Checks | `FormPagesLayoutTest`. |

## The envelope is the way to the messages (2026-12-12)

| Point | Decision |
|---|---|
| What | The messages are behind the envelope in the header, on every width and in every theme, with the unread count; the menu's entry "PM" is gone. As the reference, where the app had both on phones and only the entry on wide screens. |
| Why | New messages show on every page, and the menu keeps to one row at 1024 px ("Messages" in it needed two). Weighed: on a computer no word stands beside the symbol; screen readers hear "Messages, 3 unread". |
| Other themes | The envelope takes the ink of the menu, its count the theme's main color. From 768 to 1023 px brand, envelope and account now share the first row and the menu stands below; before, the account stood under the menu. Theme 42 keeps that order on wide screens too. |
| The "?" | Outside Daylight it stands on the surface with a thin ring; on the border color it was too faint in blossom. |
| Agreed | By the user on 2026-12-12, after seeing both versions. |
| Checks | `HeaderInboxLinkTest`, `theme_contrast.spec.ts` ("the envelope in the header shows and is readable": every theme at 320, 768 and 1280 px), `season.spec.ts` (one row at 1024 px). |

## Headings, cards and tables in the app (2026-12-12)

Only the Daylight theme, unless it says otherwise.

| Point | Decision |
|---|---|
| Headings | A page's heading grows from 2.1 to 3.25 rem with the window, a match's headline from 1.9 to 3 rem; before, 2.25 and 1.875 rem on every width. |
| Cards | The title stands on the card without a band and line, 1.4 rem, with the reference's padding (1.25 rem, from 768 px 1.75 rem). Since 2026-12-16 "What happens" on a page that asks first too (before, 1.125 rem). |
| Links on the band | Since 2026-12-16 the trail and Cancel are ultramarine in Daylight, as every link; before, the band's ink, which other themes keep (a dark band would swallow the link colour). |
| Tables | Cells have 8 px at their sides, 12 or 16 px at the table's edges, and a 15 px header; before, 12 or 16 px throughout. |
| Match page (every theme) | Above the headline: the tag "Official" or "Fun match", then "4 teams" from three on, the time and the length, parted by space, so no line starts with a dot; before, one sentence with dots. Players' names are bold, their ratings a little smaller. |
| Players (every theme) | The page has its heading "Players"; before, it had none. |
| Checks | `daylight_pages.spec.ts`, `MatchShowPageTest`, `match_show.spec.ts`. |

## The content column is 1216 px (2026-12-12)

| Point | Decision |
|---|---|
| What | On wide screens the content is 1216 px wide at most, as in the app and its other themes. The reference had 1088 px and follows the app (`--container` 80 rem, before 72). |
| Asked | Two specialists and nine players in different roles, all played by agents, compared both blind on pictures. Design and accessibility 3 for 1216 and 4 for 1088, the maintainer 4 and 3; the players 3.7 and 3.8: three for 1088, two for 1216, four saw no difference. |
| For 1088 | Name and number stand a little closer in the lists (about 375 instead of 450 px on the team list), and a row fits a screen magnifier better. |
| Against it | "Your team" on the home page loses its column "Played", the statistics of a team wrap into two rows, a long team name takes three lines instead of two. |
| Not from the width | The gap comes from the name's column, which takes all the spare room. Capping it was asked on its own, see below. |
| Found by them | The text under the tabs of the team list touched them, and "Official matches" reached 9 px into the card's padding; both fixed. |
| Agreed | By the user on 2026-12-12. |
| Checks | `daylight_pages.spec.ts`, `design/_tools/test_pages.py`. |

## The result's header stands over its numbers (2026-12-12)

| Point | Decision |
|---|---|
| Problem | On the match page "Score" ended 13 px right of its numbers, and the change stood 12 px from the score, so "8 ↑+45" read as one value. Found by the players and specialists who compared the name column. |
| Cause | Every row is a grid of its own with a last column as wide as its content (`minmax(9rem, max-content)`), so the header and the rows differed. |
| Now | The last column is 11.5 rem wide in the header and in every row, in the reference and in the app. The widest values fit on one line in every theme. |
| Checks | `match_show.spec.ts`, `design/_tools/test_pages.py`. |

## The name column keeps the spare room (2026-12-12)

| Point | Decision |
|---|---|
| Question | Should the numbers of the team list, the match list and a match's result stand right after a name column of 22 rem at most, with the spare room at the end of the row or shared by the columns? |
| Decision | No, by the user: the name column takes the spare room and the numbers stand at the right edge, as decided on 2026-10-09. |
| Asked | Nine players in different roles and two specialists, all played by agents, who did not know each other's answers. The players gave 2.7 as it is, 4.3 with the room at the end, 3.1 shared. Design and accessibility found the room at the end the least finished; the maintainer preferred it for the matches. |
| Same day | The headers of number columns (Rating, Activity, Members) are words, so they take the text face, here and in the app. The strip right of "Join" on the team list stays: closing it would move the numbers further from the names. |
| Known price | At 1280 px a name in the match list stands 607 to 742 px from its score, and a 2x screen magnifier does not show both at once. |

## Team and player page in the app: headings above one surface (2026-12-12)

| Point | Decision |
|---|---|
| Before | In the app every part was a card with its heading inside, and tables stood in it as a second frame. |
| Now | As on the pages here, in every theme: the heading and its sentence stand on the page, the content on one surface under it (`components/_page-section.scss`). Tables have the full width, so on phones the match list gains the room of the card's padding. "About the team" and "Statistics" share the row 7 to 5; the player's statistics are 34 rem wide at most. |
| Design system | The rule is now written down in `docs/design/daylight.md` ("Cards only for things"); the pages here already showed it. |
| Details | Since the same day: small labels in slate beside the facts and a bold rating, the order of the match list in bold with its explanation beside it, "Won", "Lost" or "1st of 3" in bold (on the home page's list too), a late entry in amber, "Captain" on sky, and country and last visit under the callsign on phones. |
| Late entries, flags | The note "Entered 12 days after the match" has its frame and clock in the match list and in the list of rating changes (`components/late_tag.html.twig`), the roster's line on phones its flag. |
| Only in the app | Who has no team sees "Join" in the team list. On phones it stands under the team's line, so the names keep their words whole (before, "Cummer-ata," at 320 px). Gone since 2026-12-18, see "Team list: nothing about joining". |
| Found on the way | The contrast test never opened these two pages. The line under a team's name was too faint in 42 and Sky Blue, the sort headings in Cream, Fabulous and Simple Orange; both fixed. The sorted heading now has only its arrow, the other one the line of a link, as here. |
| Checks | `SectionSurfacesPageTest`, `UserShowPageTest`, `theme_contrast.spec.ts` (with both pages now), `daylight_pages.spec.ts`. |

## Tags, buttons, and the heads of the lists in the app (2026-12-12)

| Point | Decision |
|---|---|
| Tags and buttons | In the app's Daylight as here: tags are filled (sky, a fun match amber), buttons bold with an edge of 2 px and at least 44 px high, page links blue without a line. Other themes keep their own look. |
| Home page | The welcome has its smaller size again (the larger headings of the same day had caught it), and the last matches under "Your team" have no frame of their own. |
| Players | "Community" and the sentence with the number of players above the list, "All players" as a heading on the page, "Callsign" instead of "Name". The team list has "League table". |
| Team invitations | Breadcrumb, heading on the page, and the table as the one surface; in sentence case. |
| Header | The envelope, the brand and the menu keep readable colours under the mouse in every theme (the user saw the envelope vanish in Daylight). |
| Footer | The time zone stands at its start, the theme at its end, named in words ("Simple orange") and 44 px high. |
| Open | The footer's groups (Rules, FAQ, Links, Contact) wait for those pages. The list of bans exists since 2026-12-15: see [below](#the-way-to-the-bans-from-the-players-2026-12-23). |
| Checks | `daylight_pages.spec.ts`, `theme_contrast.spec.ts`, `UserListPageTest`, `TeamInvitationListPageTest`. |

## Players: every column sorts (2026-12-12)

| Point | Decision |
|---|---|
| Order | Most recently seen first (the user): the page is for seeing who is around. Before, the app listed the oldest account first. |
| Headings | Every column sorts the whole list, over all pages, and a second click turns it round ("I see no reason to keep the players from it", the user). Names start from A, numbers and dates from the highest. Phones show Callsign and Last seen, so they sort by those two. |
| Without a value | Never seen and no country stand at the end in both directions. Players without a team come first from A to Z: a captain finds them together, as on the old website. Equal values go by callsign. |
| Words | The line under "All players" names the order. "Most recently seen first", because "Last seen first" can be read as longest ago. The page's head says that Last seen is the last visit to this website, not the last game. |
| Asked | Roles played by AI, shown the pictures without a recommendation: nine players gave the oldest account first 1.2 of 5, last seen first 3.6, by callsign 3.1, and sortable headings 4.4 (first choice of six). The designer and the maintainer would have sorted only Callsign and Last seen. |
| For the app | Done with it: `PlayerSortEnum`, `UserService::getListPage()`. PHP sorts, because Rating, Activity, and Last seen are worked out there; with 273 players that takes about 25 ms. Sorting reloads only the list, as on the team page, so "Online now" stays. |
| Search | Since 2026-12-14, see "Players: the search". |
| Checks | `design/_tools/test_pages.py` (`PlayersListOrderTest`); `PlayerListOrderTest`, `UserListPageTest`, `player_sort.spec.ts` |

## Page links: numbers on phones, the line in words (2026-12-15)

| Point | Decision |
|---|---|
| Why | A screen reader user heard "Matches 1–20 of 64" as "120 of 64" (NVDA, see "Rating ledger pages", Later). In the app the line said only "201–250 of 517", without naming what it counts. Seven AI-played roles missed a page count and a way to the oldest page on phones. |
| Decision | Draft 1 of three (the user; first draft 0, then changed): GOV.UK's pattern ([GOV.UK pagination](https://design-system.service.gov.uk/components/pagination/)). Phones show the first, the current and the last page with "…" between, and Previous and Next as arrows whose words stay for screen readers; a Previous or Next that leads nowhere is left out there. Wider screens (48em) add the page on each side of the current one and show the words beside the arrows. Each number is named "Page 5"; the current one is marked. |
| The line | Says what it counts and "to" in words: "Matches 201 to 250 of 517", "Players 1 to 50 of 273", "News …", "Bans …". The team page's rating list said it this way already. |
| Two rows | The phones' and the wide screens' numbers are two rows in the list, and only one is shown: the hidden one is gone for screen readers too. A gap of one page shows that page, as before. |
| Not taken | Draft 0: the links as they were, only the line in words (the user's first choice). Draft 2: "Page 5 of 11" with First, Previous, Next, Last on phones. Nine AI-played roles rated drafts 0, 1 and 2 at 3.0, 3.4 and 4.0; six put draft 2 first, the captain, the veteran and the referee draft 1. |
| Known price | Arrows alone on phones: two roles hesitated at them. Page 9 of 11 is Last and two taps of Previous away. |
| Pages | `matches` (page 1), `matches-page-4`, `matches-page-5` |
| Drafts | `var/mockups/pagination/pagination-drafts.png` (not in the repository) |
| Checks | `PagerLineTest`, `test_pager.mjs` |

## Matches: the search (2026-12-15)

| Point | Decision |
|---|---|
| Why | The list has pages of 50; who looks for one match, or all matches of two teams, has to page through it. |
| Old website | One text for a team's name (whole, or with `*`) or a time from its beginning ("2013-01" was January 2013), up to 3200 matches on one page; the team list linked to it. The league site in use has no search, only All, Official and FM. |
| Asked | Twelve roles played by AI, openly and before any draft. Highest needs (0 to 5): all matches of two teams 3.4, part of a team's name 2.8, a month or a year 2.6, a day 2.2, the type 1.9; more per page, season, player and who entered it below 1.5. Phone players, referees and new players wanted the newest matches near the top. |
| Decision | Three fields, folded behind "Search matches" (the user, out of four drafts): Team, Against (optional) and When, with a secondary Search button. Folded like the player search, which folds since then too. |
| Two teams | Both took part, also in a match of three or more teams. One team never fills both fields, so "qzx ornen" against "ornen" finds nothing. A second team alone counts as the team. |
| Finds | A part of a team's name, without regard to case and accents ("ornen" finds "Ørnen"), deactivated teams included. |
| When | Any time, Last 12 months, then each year from the newest match to the oldest. A year's result links its months up to this one ("Jan" to "Dec", each named "January 2026" for screen readers), only when it found matches. A month (`when=2013-01`, the old website's way) is offered in When while it is chosen. Years and months are counted in UTC, as the list writes its times. |
| Result | A page of its own with an address: the heading says what was asked ("Matches of “treutel” against “leffler” in 2026"), then "2 matches found, newest first." and "Show all matches"; no introduction. The focus goes to the heading on the first page, without a ring. Page links keep the search. |
| Nobody found | "No matches of teams matching “kreutz”", "Try fewer letters." when a name was asked ("Try fewer letters or any map." with a map as well), and no empty table. |
| Map (2026-12-28) | A fourth field; see "Matches: a map in the search and in the latest results". |
| Phones | Team, Against, and Map on lines of their own; When beside the button from 24em. Narrower, the button's room for "Searching…" would cut "September 2026" and "Last 12 months", so When takes its own line there. |
| Not taken | Proposal 1 (the three fields always open) pushes the first match on phones about a screen half down. Proposals 3 and 4 (Team and When only, Against on the result page or via a link on the match page) were shorter, but two teams need two steps. |
| Pages | `matches` (folded), `matches-search`, `matches-search-team`, `matches-year`, `matches-month`, `matches-map`, `matches-search-none` (open) |
| For the app | Done with it: `App\Dto\MatchSearch`, `MatchRepository::createSearchQueryBuilder()`, `templates/pages/match/_search.html.twig`. |
| Checks | `MatchesSearchTest`, `test_players.mjs`; `MatchSearchTest`, `MatchListSearchPageTest`, `match_search.spec.ts` |

## Players: the search (2026-12-14)

| Point | Decision |
|---|---|
| Why | The list has pages of 50, so the browser's own search no longer finds everybody. The old website had a search and all players on one page. |
| Old website | Player name, team name, BZID, or date joined, for all, for members of a team, or for players without one. A name had to be typed in full or with `*`. |
| Asked | Twelve roles played by AI, openly and before any draft: eleven wanted a part of the callsign among their first two wishes, four the players without a team; the admin wanted the BZID. Nobody needed the date, wildcards, or the country. |
| Decision | One field for all three and a choice who to show (the user, out of three drafts). The others were a field with a link to the players without a team, and a field with a tick box; the roles had put the one with the link slightly ahead (3.9, 3.5, 3.7 of 5). |
| Place | On top of the page, above "Online now": on phones the list starts almost two screens further down. |
| Finds | A part of the callsign or of the team's name, without regard to case and accents ("lokke" finds "Løkke"), or the whole BZID. Such a row shows the BZID, or nobody sees why the player is there. |
| Known price | A short text finds many: "k" also finds everybody whose team has a k. |
| Folded (2026-12-15) | Behind one line, "Search players" with a chevron, open on a result page: the user, when choosing the folded search for the match list. Unfolded, it took about 220 px on phones and pushed "Online now" and the list down that much. |
| Result | A page of its own with an address: the heading says what was asked, then the number and "Show all players". No "Online now" and no introduction. The order stays the list's own and the headings sort within the search; "best match first" would make the arrow untrue. |
| Nobody found | "No player without a team matches “kreutz”", "Try fewer letters.", and no empty table. |
| Form | Both labels are visible, the button is secondary and sends the form, so it works without JavaScript. The choice says "All", "On a team", "No team": these fit beside the button at 320 px. The focus goes to the heading of the result. |
| Pages | `players` (folded), `players-search`, `players-search-bzid`, `players-without-team`, `players-search-none` (open) |
| For the app | Done with it: `App\Dto\PlayerSearch`, `templates/pages/user/_search.html.twig`. Former callsigns, wanted by the admin and the veteran, are not stored. |
| Checks | `PlayersSearchTest`; `PlayerSearchTest`, `UserListSearchPageTest`, `player_search.spec.ts` |

## Players: team and country under the callsign on narrow tablets (2026-12-14)

| Point | Decision |
|---|---|
| Found | In the app, between 640 and 1023 px, seven columns left the callsigns so little room that they stood letter under letter, up to 400 px high, in every theme. The names here are shorter, so this reference did not show it. |
| Now | Until about 960 px team and country stay in the line under the callsign, as on phones; Rating, Activity, and Last seen keep their columns. Nothing is lost, and nothing scrolls sideways. |
| Joined | As decided on 2026-10-26, not on tablets. The app shows it from about 960 px, where its columns fit. |
| Decided by | A repair made while building the search; the user was told on 2026-12-14. |
| Checks | `design/_tools/test_players.mjs`, `tests/e2e/user_list.spec.ts` |

## Seasons and the server list in the app (2026-12-13)

| Point | Decision |
|---|---|
| Why | These two had no page here (the season has one since 2026-12-28), so they follow the written rules (`docs/design/daylight.md`, "Cards only for things") and the pages that do. |
| Season page | The season's name, "Running" or "Ended", its months and the points stand on the page as its head; "Team standings", "Season in numbers", "Most active players" and "Past seasons" are headings on the page with one surface each. Before, every part was a card with its heading inside. The sentence about the rating and the one about activity stand above their table instead of at its end. Wins, draws, losses and rating keep room between them on wide screens. |
| Server list | One row per server on phones too: owner, address, last update, and the buttons stand under the name, the number of players beside it. Before, each server fell apart into a card of label lines, the last list to do so. The name is the row's heading; "Last update" in sentence case. |
| Tags on the page | "Running" was dark on dark in the theme 42, and "Official" in the head of a match had been all along (6x7 and Blossom draw a gradient too, which the contrast check leaves undecided). The tag brings the surface of a card now, in every theme. |
| Checks | `SectionSurfacesPageTest`, `ServerListPageTest`, `theme_contrast.spec.ts` ("a tag in the head of a page"), `min_width.spec.ts`. |

## E-mail notifications (2026-12-13)

Asked by the user: e-mail about unread private messages, opt-in, for players who are not on the
website every day. The pages are `email-notifications-start`, `-sent`, `email-notifications` and
`-off`; the rules behind them are in `docs/domain/messaging.md`.

| Point | Decision |
|---|---|
| Way in | Only "E-mail notifications" in the account menu (the user). Nine roles played by AI gave it 4.0 of 5, a line on the profile 2.7, the main menu 1.9. |
| Kinds | Three tick boxes, each with a sentence (4.1 of 5). The whole row can be pressed. |
| On or off | In words at the start of the first box, never by colour or a switch alone. |
| Waiting for the mailbox | No field and no orange button: the next step is in the mail program. The address is written out, so a typing mistake shows. |
| Buttons | Save and Turn on are the main action; Turn off and Remove address are outlined. Remove is not red: nothing of the league is lost, and the address is entered again in seconds. |
| Words | "It shows sender and subject, not the text" stands on the page, because the lock screen of a phone shows it too. |
| The e-mail | One column, no pictures, the button in tangerine, sender and subject in the subject line. |
| Found on the way | In 42 and 6x7 the headings of form boxes and all notices were white on white; both bring their own ink now. |
| Checks | `design/_tools/test_pages.py` (`EmailNotificationsTest`), `email_notifications.spec.ts`, `theme_contrast.spec.ts`, `min_width.spec.ts`, `EmailSettingsPageTest`, `EmailConfirmPageTest`, `EmailTurnOffPageTest` |

## Matches: the page that asks before deleting (2026-12-14)

Agreed with the user point by point, as the entry that follows the notice after deleting a
match. The demo pages are `match-delete` (the rated match #20), `match-delete-6` (six teams,
not rated) and `match-delete-no-results` (an old match without results). The rule is in
`docs/design/daylight.md`, "Match list".

| Point | Decision |
|---|---|
| Order | The match first, then "What happens" with the button, as on `team-deactivate` (the user). Below the box, as since 2026-12-12, a phone showed the button of a six-team match before any team name. The match is one row group of the match list, so it is no longer long. |
| Who entered it | The match page's line "Entered … by … · last edited … by …" under the table (the user). Two entries of the same match have the same teams, score and date; only this line tells them apart. |
| What happens | Only what deleting this match does (the user). "The match disappears from the match list and from the pages of its teams and players." "The ratings of its teams and players, and of all later matches, are recalculated as if it had never been played.": only for a rated match (official, exactly two teams), and true for the newest one too. "The standings of its season are counted again without it.": for every official match of two or more teams, rated or not. "The match cannot be restored.": always, last and bold. |
| Edit instead | "Only a detail wrong? Edit the match instead." above the button (the user), only for those who may edit. It stands at every match, also of three teams or more, whose edit form could not be saved then: it took exactly two (the user, 2026-12-14; see "Matches: more than two teams in the form"). |
| Buttons | "Delete match #20", red, names the match; Cancel leads back to it. |
| Without results | "Played on Sun 26 Apr, 19:00 UTC. No results recorded for this match." in place of the table. Such a match is on no list and changes no rating or standings (only the season's number of matches includes it), so only the last line is left. |
| As on the list | The links, and the empty rating columns of a match that is not rated: the same table, nothing of its own to keep in step. |
| Colour vision | The red button may look dark brown with protanomaly; its words carry it. Rating changes have an arrow and a sign, the winner is bold. |
| Sources | No source settles the order. The same one is in [Confirm an action](https://design-patterns.service.justice.gov.uk/patterns/confirm-an-action/) (Ministry of Justice, experimental): heading, summary, consequences, button. The button says what it does: [confirmation dialogs](https://www.nngroup.com/articles/confirmation-dialog/). |
| Reviews | Nine roles played by AI compared both orders: six for the match first (all four admins), two for the box first (the referee and a player, who look for the players), one had no preference. A designer and a Symfony and frontend reviewer each approved with changes. |
| Checks | `design/_tools/test_pages.py` `MatchDeleteTest`. Red first. |
| For the app | Done on 2026-12-14: `templates/pages/match/delete.html.twig` with the list's own table (`_table.html.twig`). The ratings line follows `MatchRatingService::rates()`, not the match's type; the line about who entered it is shared with the match page (`_entered.html.twig`). Checked by `tests/Application/MatchDeletePageTest.php`. |
| Agreed | By the user on 2026-12-14. |

## Matches: more than two teams in the form (2026-12-15)

Game servers report matches of two to four teams, but the form took exactly two, so such a
match could not even be corrected. Agreed with the user point by point. The demo pages are
`match-create` (two teams), `match-edit-3` (match #21, three teams) and `match-edit-limit`
(the six-team match #8 in a league that allows six). The rule is in
`docs/design/daylight.md`, "Match form".

| Point | Decision |
|---|---|
| Adding | Teams are added and removed by hand, on new and on edited matches (the user). A new match starts with two. |
| Limit | None (the user). A league may set one, `match.max_teams` in `config/services.yaml`; it never refuses a match's stored number of teams. At the limit "Add a team" is gone and only "A match can have at most N teams." is left (the user): no button, not even a disabled one, as on the invitation pages. |
| Add a team | Below the teams, a secondary button, with no hint beside it (the user: the card says enough). Before, the reference had "Matches with more than two teams are not rated yet." there, behind a switch that was off. |
| Remove | "Remove team N" at the end of each team, from three teams on (the user). With two there is nothing to remove; another opponent is chosen in the Team field. Small (`btn--small`, 44 px), so it weighs less than "Add a team". Without the team's name: the button stands in that team's section (the user). |
| Official card | Two teams: "Counts toward the team and player ratings." More: "Counts toward the season standings. Matches with more than two teams are not rated." (the user). It follows the number of teams on the page; the Fun card stays. |
| Focus | After "Add a team" on the new team's Team field; after a removal on "Add a team". |
| Spacing | The actions stand a little apart from "Add a team", which belongs to the teams. |
| Colour vision | Simulated (Machado 2009, 0.6): red and green turn brown and olive, blue and purple come close; the colour words beside the dots keep them apart. |
| Reviews | A designer, a Symfony and a frontend reviewer each approved with changes; six player roles played by AI rated it 3 to 4 of 5. Taken: a smaller Remove, more room before the actions, no disabled button at the limit. Not taken (the user): a hint beside "Add a team", a shorter card text, the team's name in Remove. |
| Checks | `design/_tools/test_pages.py` `MatchFormTeamsTest`. Red first. |
| For the app | Done on 2026-12-15: `MatchEditType` (`match.max_teams`, never below a match's own teams; the card text by the teams on the page), `templates/pages/match/_form.html.twig` and `_side.html.twig` (buttons hidden until the script runs), `assets/controllers/collection_controller.js` (keys after the largest one on the page, numbers per team, the card's text), `.btn--small` and `.add-team` in the app's styles. `MatchRatingService` clears the ratings of a match that is no longer rated. Checked by `tests/Application/MatchEditMoreTeamsTest.php`, `MatchFormSectionsTest`, `tests/Form/Type/MatchEditTypeTest.php`, `tests/Service/MatchRatingServiceTest.php` and `tests/e2e/match_teams.spec.ts`. |
| Agreed | By the user on 2026-12-15. |

## Teams: a shared rank repeats its number (2026-12-15)

| Point | Decision |
|---|---|
| What | Teams with the same rating share a rank, and each row shows the number alone: "6" four times, then "10". Before, the reference wrote "=6", and "6, tied" for screen readers. |
| Why | The same as for the places on a match page ("Match page: three teams", round 1: "2nd" twice 3.9, "=2nd" 3.3): "=" is a British sports habit many do not know, the screen reader reads "equals 6", and in small type a player with low colour vision saw a minus. Equal ratings beside the numbers already say the teams are level. |
| For the app | Nothing: the app writes the number alone since the league table came in. |
| Agreed | By the user on 2026-12-15, the app's way over the reference's. |
| Checks | `TeamsActiveTest`; in the app `TeamListTabsPageTest` |

## Header: Server Tracker stays in the menu (2026-12-15)

| Point | Decision |
|---|---|
| What | Signed in, the band and the phones' Menu sheet end with "Server Tracker", as in the app; visitors do not see it. Before, the reference left it out ("Servers left the band", 2026-10-25). |
| Why | The link at the end of "Online now" shows only once the league has a server on the tracker; without one nothing else leads there, and admins add the first server on that page. |
| Players | Nine AI-played roles, not real players: B (without) 5 picks, A (keep) 4; average A 3.7, B 3.3. For B: the captain, the veteran, the referee, the phone-only player and the player with protanomaly (a shorter menu; "Online now" shows the servers). For A: the league admin, the new player, the screen reader user and the player with deuteranomaly (the first server, "where can I play?", a link at the end of a box is hard to find). |
| Width | The callsign beside the avatar shows from 1280 px; below, only the avatar, the callsign stays in the button's name. With the extra entry the band would grow past 1024 px for a 31-character callsign. The app did so already. |
| For the app | Nothing: the app has the entry for whoever may view servers, and hides the callsign below 1280 px (`themes/_daylight.scss`). |
| Agreed | By the user on 2026-12-15. |
| Checks | `HeaderTest`, `test_account_menu.mjs` |

## Forms: fields look as in the app (2026-12-16)

| Point | Decision |
|---|---|
| What | Field labels at the hint's size (15 px) in medium weight, 1 px borders in Control, a Control-grey arrow on a select; 8 px from label to field and from field to hint, 24 px to the next field. Before, the reference had bold labels at body size (17–18 px), 2 px borders, an ultramarine arrow, 6 and 12 px. A field with an error keeps its 3 px red border. |
| Why | The values stand out more than the labels, and long forms such as a match of several teams stay calm. |
| Players | Nine AI-played roles, not real players: the reference's look 5 picks, the app's 4; average 3.9 and 3.2. For the reference's: the referee, the phone player in sunlight, the players with protanomaly and deuteranomaly, the veteran with reading glasses (fields found at a glance). For the app's: the league admin, the captain, the player with ADHD, the web designer (calmer, labels do not compete with the section heading). Both sides found the app's arrow faint. |
| Not taken | The app's field height (53–55 px, the reference 48–50 px), corner radius (12 px, the reference 10 px) and space under a section heading (16 px, the reference 24 px): not part of the question. |
| Agreed | By the user on 2026-12-16, the app's look over the reference's. |
| Checks | `design/_tools/test_forms.mjs` |

## Pending invitations: Revoke under the text on phones (2026-12-16)

| Point | Decision |
|---|---|
| What | An invitation's text keeps at least 10rem. Where Revoke does not fit beside it (phones, the narrow side column at 1024 px), Revoke goes under the text, at the row's start, as in the app. Before, the button stayed on the right and squeezed the text to two or three words a line ("invited by / candido.herzog / 2 days ago;"). |
| Why | The text reads in whole lines, and the list gets shorter on a 375 px phone (291 px in the app, 315 px in the reference before). |
| Agreed | By the user on 2026-12-16, the app's way over the reference's. |
| Checks | `design/_tools/test_teams.mjs` |

## Match form: Score under the team on phones (2026-12-16)

| Point | Decision |
|---|---|
| What | Below 768 px each team's name takes the whole width and Score stands under it; from 768 px they share a line. As the reference had it. |
| Not taken | The app's Team and Score on one line on phones: each team would be about 90 px shorter, but a long name is cut in the select ("Cummerata, Jaskolsk…" at 320 px). |
| Agreed | By the user on 2026-12-16, the reference's way over the app's. |
| For the app | Since 2026-12-16: `components/_forms.scss` (`.form-row--number` below `md`). The app's Score field stays 5.5rem wide (the reference 7rem). Checks: `tests/e2e/match_teams.spec.ts`. |

## Player page: the line under the card's head (2026-12-16)

| Point | Decision |
|---|---|
| What | The player card keeps its line between the head (name, flag, actions) and the facts, 20 px from the last button and 20 px from the first fact. The other cards (the match page's "Result" and "Players") stay without one. |
| For the app | The line went on 2026-12-12 with every card head's band and line in Daylight; since 2026-12-16 it is back for the player card alone (`.player-card` in `pages/user/show.html.twig`, `themes/_daylight.scss`). Checks: `tests/e2e/daylight_pages.spec.ts`. |
| Agreed | By the user on 2026-12-16. |

## Footer: no "powered by" line (2026-12-16)

| Point | Decision |
|---|---|
| What | The footer ends with the theme picker, as in the app. Before, a muted line said "Owl League · powered by BZOWL". |
| Why | The app has no league name of its own: the band and the line would both say "BZOWL". |
| Players | AI-played roles, not real people. Five experts: "powered by BZOWL" alone as a link 3 picks, no line 2, the site name with "powered by" none. Nine players: the link 5, no line 3, the site name 1 (only once a league renames the site). The user chose no line. |
| Agreed | By the user on 2026-12-16. |
| Checks | `design/_tools/test_pages.py` (`AccountMenuTest.test_the_footer_has_no_powered_by_line`) |

## Footer: the zone of the times (2026-12-16)

| Point | Decision |
|---|---|
| What | The footer's meta part starts with "Times in Europe/Berlin (UTC+2)", as in the app; signed in, "· Change" follows and leads to the profile. The demo viewer is in Berlin. "· Change" keeps together. |
| Why | Whoever reads match times sees in which zone they stand. In the app the browser fills in the zone, so the page stays the same for everyone (HTTP caching). |
| Not taken | Where it stands on wide screens: here in the right column above the theme, beside the League links; in the app on the left, since its footer has no links yet. |
| Agreed | By the user on 2026-12-16, the app's line over none. |
| Checks | `design/_tools/test_pages.py` (`AccountMenuTest.test_the_footer_starts_with_the_zone_of_the_times`) |

## Header unread count: remembered between pages (2026-12-16)

The number at the envelope flashed on every page change: each page came without it and
asked the server again. The browser now remembers it. This reverses "a remembered unread
count", not taken on 2026-10-29 because a stale number sends players looking for messages
they have read: the message pages now correct it.

| Point | Decision |
|---|---|
| What | The number stands in the first painted frame of every page Turbo shows. After a full reload it comes with the scripts, without waiting for an answer. |
| Where it is kept | In the tab's session storage, one count at a time, with its player and the server's time. It goes with the tab. Weighed: local storage (also for new tabs, but it never expires by itself), a cookie (sent with every request, in the way of the HTTP caching), the browser's HTTP cache (cannot be cleared after reading a message), an element Turbo keeps between pages (gone after a reload). |
| Whose it is | The answer names the player. The number shows only on that player's pages, also when somebody else logs in in the same tab or in another one. |
| Corrected | The list of messages and a message carry the count themselves; reading, deleting, and sending all end there. The count the server made last wins, so Back never brings an old number. |
| Asked again | When it is 5 minutes old, on a new page too (before: on every page). So a new message may show up to 5 minutes late while the player moves around. The old number stays until the answer is there. |
| Expires | After 20 minutes without a check, less than the 24 an unused login lasts with PHP's default. |
| Login ended | After a logout, or on any page without a signed-in player, the count is deleted. When the check finds the login ended (401), the number goes, without a "?". |
| Also | When the player changes, the pages Turbo keeps in memory go too: before, Back after a logout showed the player's last pages, name included. |
| Accepted | Another tab left open shows its number until its next check. |
| For the app | `assets/lib/unread_count.js`, `assets/controllers/inbox_count_controller.js`, `assets/player_change.js`, `templates/components/inbox_link.html.twig`, `UnreadMessagesController` (`/messages/unread`, JSON, `private, no-store`). The reference pages need nothing. |
| Checks | `tests/e2e/unread_count.spec.ts` (what every painted frame shows, in Chromium, Firefox, and WebKit; the next player, logout, the end of the login), `tests/e2e/header_inbox.spec.ts`, `tests/Application/HeaderInboxLinkTest.php`. |
| Agreed | By the user on 2026-12-16. |

## Time zones: written as the field lists them (2026-12-16)

| Point | Decision |
|---|---|
| What | A zone reads "Europe / Berlin", "America / New York" wherever it shows: in the time zone field, on the player page and in the footer. Before, the reference wrote the zone's name ("Europe/Berlin", "America/New_York") everywhere, and the app did in the facts and the footer but listed "Europe / Paris" in its field (Symfony's time zone field). |
| Why | One spelling everywhere, and the field's is easier to read. |
| Agreed | By the user on 2026-12-16 ("Symfony spelling in the GUI"). |
| For the app | Since 2026-12-16: the `zone_name` filter (`DateTimeExtension::zoneName`) on the player page, `zoneName` in `assets/lib/local_time.js` for the footer. Checks: `DateTimeExtensionTest`, `UserShowPageTest`, `tests/e2e/local_time.spec.ts`. |
| Checks | `design/_tools/test_pages.py` |

## Forms in the app: field height and corners (2026-12-17)

| Point | Decision |
|---|---|
| What | In the app's Daylight, fields are 48 px high on phones and 50 px where the text grows, with 10 px corners, as here; the player picker has the same corners. Before, they were 53 and 55 px high with 12 px corners ("Not taken" in "Forms: fields look as in the app"). |
| Agreed | By the user on 2026-12-17, after a comparison in real CSS. |
| For the app | `themes/_daylight.scss` (`.form-input`, `.form-select`, `.form-textarea`, `.form-multiselect`; `--picker-radius`). Checks: `tests/e2e/daylight_pages.spec.ts`. |

## Forms: 16 px under a section heading (2026-12-17)

| Point | Decision |
|---|---|
| What | A form section's heading ("Team", "Team 1") stands 16 px above its first field, as in the app; before, 24 px here. |
| Why | 24 px is the space between two fields: the heading would stand as far from its fields as they stand from each other. Closer, it reads as their head. |
| Agreed | By the user on 2026-12-17, the app's way over the reference's. |
| Checks | `design/_tools/test_forms.mjs` |

## Actions: the red one's distance when the row wraps (2026-12-17)

| Point | Decision |
|---|---|
| What | On one line the red action (Delete, Deactivate) stands 24 px from the button before it, the others 12 px apart, at every width. When the row wraps and the red action starts a line of its own, it starts at the left edge. Before, it kept a 12 px indent there: the extra space was its own start margin, which moves with it onto the new line. Now the space ends the button before it (`:has(+ .btn--danger)`), the same in the app. |
| Players | AI-played experts, not real people, in three rounds. The indent is a defect (four of four). On phones a red action on its own line needs no extra space: colour, label, the bin and the page that asks first set it apart (three of four; one would always give it its own line). On wide screens the 24 px stay (three of four): a cue that does not rest on colour, since orange and red come close for protanomaly and Deactivate has no icon; one found it adds little for a mouse. Pushing it to the far end was refused by all. |
| Agreed | By the user on 2026-12-17. |
| Open | Deactivate has no icon; two rounds of experts noted it. |
| For the app | `components/_page-actions.scss`. Checks: `tests/e2e/daylight_pages.spec.ts`. |
| Checks | `design/_tools/test_players.mjs` |

## Actions: Deactivate with an icon (2026-12-17)

| Point | Decision |
|---|---|
| What | "Deactivate" carries Lucide's `power-off` (a power symbol with a slash), as "Delete" carries the bin. Before, it was the only red action without an icon, so for protanomaly and deuteranomaly its warning rested on red beside orange. |
| Players | AI-played experts, not real people: power-off 2 (the word "deactivate"; Lucide tags it "deactivated"), power 1 (the clearest shape at 18 px), archive 1 (the league admin: "kept, not destroyed"). None for ban (player bans; "forbidden") or for no icon. Seen at 18 px on a phone, the slash makes power-off busier than power; the user chose power-off. |
| Agreed | By the user on 2026-12-17. |
| For the app | `pages/team/_actions.html.twig`, `assets/icons/lucide/power-off.svg` (`ux:icons:import`). Checks: `TeamDeactivatePageTest`. |
| Checks | `design/_tools/test_pages.py` (`DangerActionIconTest`) |

## Actions: Deactivate text only again (2026-12-17)

| Point | Decision |
|---|---|
| What | "Deactivate" is text only again; the icon of "Actions: Deactivate with an icon" is taken back the same day. The rule "Symbols sparingly" now says that red does not imply an icon: the bin is for final deletion only. "Reactivate" stays text only too. |
| Why | Its premise did not hold. The red (#c42b2b, relative luminance 0.14) is far darker than the orange primary (0.40), with white text on it against dark text, filled against the outlines, last in the row and 24 px apart, so protanomaly and deuteranomaly tell it apart without the hue. What was left was "every red button gets an icon", more of the same that the site owner saw as a tell of a mistake, once a panel began to put the plain power symbol on Reactivate. |
| Players | AI-played experts, not real people, in a fresh review: a mistake for four of five (designer, accessibility, writer, design-system maintainer); the league admin would have kept it to avoid churn. On Reactivate an earlier panel split 3 to 2 for the icon on the team page and 4 to 1 against it on the submit button. |
| Kept | The icon files `assets/icons/lucide/power-off.svg` and `design/_tools/icons/power-off.svg` stay. |
| Agreed | By the user on 2026-12-17. |
| Checks | `TeamDeactivatePageTest`; `design/_tools/test_pages.py` (`DangerActionIconTest`) |

## Intro text, theme select and the empty picker in the app (2026-12-17)

| Point | Decision |
|---|---|
| What | The app follows the reference in three places. The sentence under a page's title is 1.15rem in slate, at most 60ch wide, on every page that has one; "Deactivated teams" and "Reactivate {team}" showed it as plain text. The theme select in the footer looks as every other select (own arrow, 10 px corners), its label in the normal weight. A picker for one player shows "×" only once a player is chosen. |
| Why | The same thing looks the same on every page. "×" on an empty field offers to clear nothing. |
| Height (2026-12-27) | The theme select is at least 44 px high here too, as decided for the app on 2026-12-12; it was 40. Check: `design/_tools/test_sections.mjs`. |
| Themes | Text size and theme select: Daylight only. The "×": every theme. |
| For the app | `.page-lede`, `.match-list-intro` and `.theme-switcher` in `themes/_daylight.scss`; the arrow in `utilities/_chevron.scss`, shared with `.form-select`; `components/_picker.scss`. |
| Checks | `TeamReactivateTeamPageTest`, `TeamDeactivatedListPageTest`, `tests/e2e/daylight_pages.spec.ts`, `tests/e2e/theme_contrast.spec.ts` |

## Match form: width in the app (2026-12-17)

| Point | Decision |
|---|---|
| What | The app's match form is 60rem wide at most and Score 7rem, as on `match-create` (before: 48rem and 5.5rem). A team card without "Remove team N" ends at the same distance as the other sections. Every theme. |
| Why | Two teams stand side by side there; at 48rem the team names and the colours had too little room. |
| For the app | `.match-form` in `pages/match.scss`, `.form-row--number` in `components/_forms.scss`. Other forms keep 48rem. |
| Checks | `tests/e2e/match_teams.spec.ts` |

## Page titles: 16 px above and below, as in the app (2026-12-17)

| Point | Decision |
|---|---|
| What | The reference takes the app's distances: 16 px between breadcrumb and what follows it, and 16 px between a title and the form, the cards or the quoted message under it, at every width (before: 32 px, 40 px on wide screens). After a sentence under the title and before a section with its own heading the distance between parts stays. The app does not change. |
| Considered | The reference's 32/40 px on both sides, and 16 px above with 32/40 px below. |
| Players | AI-played experts, not real people: 16 px above and more room below for phones (three of five), split on wide screens; the referee wanted 16/16, fields and buttons first. |
| Agreed | By the user on 2026-12-17: 16/16. |
| Checks | `design/_tools/test_forms.mjs`, `tests/e2e/daylight_pages.spec.ts` |

## Kicker and sentence belong to the title, in the app (2026-12-17)

| Point | Decision |
|---|---|
| What | In the app the sentence under a title stands 8 px below it on every page, and the kicker ("Community", "League table") 8 px above it, as here. Before, "Matches" had 8 px and the others 16 px, and the kicker touched the title's line. Every theme. |
| For the app | `.page-kicker`, `.page-lede` in `components/_page-section.scss`. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Team page in the app: the rating and the description (2026-12-17)

| Point | Decision |
|---|---|
| For the app | The rating in a team's head is large, bold and in ink, as `.rating--large` here (before: small print), and a line parts the team's description from the facts above it. Daylight only (`themes/_daylight.scss`). |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Tables in the app: inset lines and bold names (2026-12-18)

| Point | Decision |
|---|---|
| What | The app's tables follow the reference: the lines end 16 px before the edge of the card (before: at the edge, except in the match list), and the name a row is about is bold in the lists of teams and players, the roster and the season's two tables. |
| On the narrowest phones | Cards under 20rem keep 8 px, here too: with 16 px, names broke within a word at 320 px. |
| Long names | A long team name on "Deactivate {team}" breaks, so rating and members stay in view at 320 px, here too. Callsigns in the season's player table break at their seams, as in the roster. |
| Cost | On phones some lines under a name wrap once more; the opponents table scrolls sideways up to 460 px (before: 440 px). |
| Agreed | By the user on 2026-12-18, with screenshots of both. |
| For the app | `themes/_daylight.scss`, Daylight only; the long name in `components/_forms.scss` and the season's callsigns in every theme. The room is the table's margin, not the card's padding, so the column queries still measure the whole card. A ledger already stands in a card with padding. |
| Checks | `design/_tools/test_teams.mjs`, `tests/e2e/daylight_pages.spec.ts`, `tests/e2e/min_width.spec.ts` |

## Team list in the app: rank, rating and close lines (2026-12-18)

| Point | Decision |
|---|---|
| What | As here: in the ranking of the active teams the rating is bold and 1.15rem; inactive and deactivated teams are not ranked, theirs stays regular. In every ranking, the season's too, the rank is bold, in slate and starts at the left. In every table the headings are bold with a 2 px line under them, a name on two lines stands close, and so does the line under it. |
| On the narrowest phones | Cards under 20rem keep 4 px before a ranking's numbers, so "Oberbrunner" stays whole in the season's table at 320 px. |
| For the app | `themes/_daylight.scss`, Daylight only; `.col-rating` in the ranking's template. The season's ratings stay regular: its points decide. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Team list: nothing about joining (2026-12-18)

| Point | Decision |
|---|---|
| What | The app's team list has no "Join" any more, as here (before: a green button per row for players without a team). Joining is on the team's page only: the button "Join team" and the line "Joining" in words. |
| Why | The list is read for the ranking, and its table is the same for every viewer, which caching needs. Nobody joins before seeing the team's page. |
| Considered | (1 to 5, with few and with nearly all teams open) a link "Join" for players without a team 3.6 and 2.1; a tag "Open" 2.8 and 1.6; nothing 3.0 and 3.7; "Open to join" or "Invite only" in words 3.6 and 3.1. |
| Players | Nine AI-played people, not real ones, each asked before seeing the pictures too. All nine expect to join on the team's page, and all nine read "Open" alone as unclear ("open for matches", "recruiting"). Four picked nothing (both captains, the phone player, the league admin), four the words (the new player, the returning one, the two with low colour vision), the screen reader user "Open to join" for players without a team only. |
| Cost | Who looks for a team learns on its page whether it takes everybody. If many ask, the words "Open to join" and "Invite only" for everybody are the next step. |
| Agreed | By the user on 2026-12-18, with screenshots of the four. |
| Checks | `TeamListTabsPageTest`, `tests/e2e/daylight_pages.spec.ts` |

## News and messages in the app: small sizes (2026-12-18)

| Point | Decision |
|---|---|
| What | As here: on the news page date and author stand right under an entry's title, whose lines stand close; "New" in the message list is 12 px with 6 px corners (before: a larger pill). |
| The fold | "What do the rank images mean?" is one line, 46 px high, so the list stays close to what follows (86 px here until 2027-01-01). |
| Not taken | The player card's head keeps the padding of every card in the app. |
| For the app | `themes/_daylight.scss`, Daylight only. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Team list: 16 px around the tabs, as in the app (2026-12-18)

| Point | Decision |
|---|---|
| What | Title, tabs, the text under them and the table stand 16 px apart at every width, here too (before: 4, 32 and 32 px on phones, 4, 40 and 40 px on wide screens). The app does not change. |
| Why | The text explains the table, so it stays close to it; the title touched the tabs. |
| Agreed | By the user on 2026-12-18, with screenshots of both. |
| Checks | `design/_tools/test_teams.mjs`, `tests/e2e/daylight_pages.spec.ts` |

## Players and matches in the app: search and page numbers (2026-12-18)

| Point | Decision |
|---|---|
| What | As here: "Search players" and "Search matches" stand 16 px under the sentence above them (before: 24 px), and page numbers 16 px under their list (before: 32 px), under every list that has them. Every theme. |
| Why | The search belongs to the head, the numbers to the list. |
| For the app | `components/_search-fold.scss`, `components/_pagination.scss`. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Forms, messages and cards in the app: sizes as here (2026-12-18)

| Point | Decision |
|---|---|
| Cards | Form sections, a message and the news have the padding of every card: 20 px on phones, 28 px from 48rem on (before: 24 and 32 px). |
| Forms | Section headings as bold as the page's, a box to tick of 1.2rem with its words in the text's size on one line, 44 px high to hit, and all fields start their text at the same edge. A team's description has 12 lines (before, on phones: two and a half for up to 5,000 characters). A player's initial is as large as a picture, 64 px (before: 36 px). |
| Message | The subject heads its card, 28 px on phones and 40 px on wide screens (before: as large as a page's title). |
| Your team | The heading of the last matches starts where the card's text does, without a line of its own. |
| Themes | Daylight only, but the 12 lines and the initial: every theme. |
| For the app | `themes/_daylight.scss`, `.picture-field` in `pages/team.scss`, `rows` in `TeamEditType` and `TeamCreateType`. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Invitations and the match page in the app (2026-12-19)

| Point | Decision |
|---|---|
| Accept and Decline | As every page that asks first since 2026-12-12: the question heads the page, "What happens" and the buttons stand in the `.confirm` column (before: everything in one card over the full width). |
| A team's name in a sentence | It breaks at its spaces, not at a hyphen, as `team_name()` here (the filter `team_name`). A hyphenated word over 15 letters may break at its hyphen; before, a name of 50 characters ran out of the card at 320 px on the invite page. |
| Match page, every theme | 24 px between result, players and the entry line, which starts with the cards; 32 px above the other matches (before: 32 twice, and 64). The number of teams is a tag as "Official" is. The dot of a team's colour is 0.95em (before 0.75em). |
| Match page, Daylight | Only the time is dark in the line above the headline; the team colours are those of the reference. |
| Corrected here | The notice "Invitation" had its text on the right half of a wide page and its title at 27 px: since 2026-12-16 it shared the class `.invitation` with the rows of "Pending invitations" (now `.person--invitation`), and a notice's title as a heading was not set back to the text's size. The heading of the other matches touched its table; now 12 px, as every section. |
| Checks | `TeamInvitationAnswerPageTest`, `TeamNameExtensionTest`, `MatchShowPageTest`, `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_teams.mjs`, `design/_tools/test_match.mjs` |

## Invitations: 14 days, and until when to the minute (2026-12-19)

| Point | Decision |
|---|---|
| How long | 14 days instead of 7 (the user), in the app and here. Invitations already sent keep their date; the league's message "expired after … days" counts the days of that invitation. The old website had 7 days too. |
| Until when | The notice on the team's page, the one after sending and "This invitation expired on …" name day, time and zone, "Fri 9 Oct, 21:10 UTC", on one line (the user; before, here only the day). An invitation ends to the minute: "Fri 9 Oct" sounds like the whole Friday and may be over at 00:11. And a day is only true in one time zone, which only a clock time names. |
| Elsewhere | The page that asks before inviting keeps the day: the invitation is made a little later, so a minute would be wrong. "Pending invitations" stays relative ("expires in 12 days"), the overview keeps day and time, on phones the day. |
| On phones | In a notice the date stays on one line while it fits; with a long zone ("UTC+5:30") it breaks at 320 px rather than run out of the box. |
| How long, asked too | Eight AI-played people, knowing the user leaned to 14: 30 days 4.3 of 5, 14 days 3.9, no end 3.1, 7 days 2.1; first choices 3, 3, 2, 0. No common number: [GitHub](https://docs.github.com/en/organizations/managing-membership-in-your-organization/inviting-users-to-join-your-organization) 7 days, [Slack](https://slack.com/help/articles/360060363633-Manage-pending-invitations-and-invite-links-for-your-workspace) and [Google Groups](https://support.google.com/groups/answer/2465464?hl=en) 30, by e-mail or link. Here the player logs in to accept, so the end tidies up and protects nothing. |
| Players | AI-played, not real people. Nine: day and time 3.9 of 5 (five first choices), "in 5 days" 3.2, the day alone 3.0; with the day alone six thought they had until Friday night. Four experts (UX, accessibility, Symfony, frontend): day and time, all four; they knew the user leaned that way. |
| Checks | `TeamInvitationNotificationSubscriberTest`, `TeamInvitationNoticeTest`, `design/_tools/test_pages.py` |

## Online now, pages that ask first, recent matches: the app as here (2026-12-19)

| Point | Decision |
|---|---|
| Online now | The names are links to the eye too, blue and underlined, and the whole card leads to the player, as decided on 2026-10-26 ("Names as links"); in the app they stood in plain ink and only the name could be hit. The box has the padding of every card. The larger target: every theme. |
| Pages that ask first | The buttons stand 20 px under the last sentence (before: 32). After a list, a form that starts with a field keeps its room. |
| Recent matches | The sentence above the table starts with the table's lines. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Buttons: one height, the size of the reference (2026-12-19)

| Point | Decision |
|---|---|
| What | In the app every button in a page is 44 px high and has 1.1rem at its sides; "Cancel" stands 24 px after the button before it. Before, they were 45 to 50 px high, depending on the label, and 13 px wider; "Cancel" stood 32 px away. Small buttons have 0.8rem at their sides. |
| Not changed | The search's button is as high as the fields beside it. The other themes keep their size. |
| Agreed | By the user on 2026-12-19, after a draft with both side by side. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## The parts of a page: 32 px apart (2026-12-19)

| Point | Decision |
|---|---|
| What | The parts of a page stand 32 px apart, on every page and at every width. Before, the reference had 40 px on wide screens, but 32 px between the lower parts of a team page and 24 px on a player page; the app had 32 px. The app does not change. |
| Considered | 40 px on wide screens, on every page. |
| Agreed | By the user on 2026-12-19, after a draft with both at 1280 px. |
| Checks | `design/_tools/test_sections.mjs` |

## Lists and records: small differences settled (2026-12-19)

| Point | Decision |
|---|---|
| Last rating | On the Inactive tab and in the deactivated teams the reference had the ratings at the left of their column; they end at the right edge as every number does ("Rating and Members are right-aligned as in every Daylight table"). The app was right. |
| All players | The sentence stands 12 px under its heading, as under "Recent matches"; here it touched the heading. The app was right. |
| Never played | "none · founded …" in the app is the muted grey of every empty value, in every theme. |
| Official matches | In Daylight the total of a record stands beside Won, Drawn and Lost without a line before it, as here. The other themes keep the line. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_teams.mjs`, `design/_tools/test_sections.mjs` |

## Tab bar and breadcrumb: the sizes of the app (2026-12-19)

| Point | Decision |
|---|---|
| Tab bar | Its words are 14 px, the floor for small print (before: 12 px, left open under "Fallback" as a point of its own), and the bar is 65 px high (before: 61). They fit at 320 px. The app has had both. |
| Breadcrumb | A link in it is a target 40 px high (before: 35), so the title stands 5 px lower, as in the app. |
| Checks | `design/_tools/test_sections.mjs` |

## The focus frame: one for everything (2026-12-19)

| Point | Decision |
|---|---|
| What | In Daylight the app shows the reference's frame on whatever has the focus, fields, choices, buttons, and links: 3 px, ultramarine deep, 2 px off. A field keeps its own line, grey or red with an error. Before, fields had a thin blue line with a pale glow, choices the glow alone, buttons and links a frame of 2 px. The other themes keep theirs. |
| Why | The glow has a contrast of 1.4:1 where 3:1 is asked ([WCAG 1.4.11](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html)), and on a choice it was the only sign. Forced colours drop a shadow and keep an outline. |
| Considered | The app's frame, and a thick frame at the field's edge without a gap. Played by AI: a designer gave them 2 and 3.5 of 5 and the reference 4, an accessibility specialist 2, 4, and 5, eight players 2.5, 3.75, and 4.4. With an error, red and blue run into each other without the gap. |
| Against it | The frame shows on every click into a text field too; two of the eight players found that loud around a large one. |
| Choices on cards | The frame goes around the whole card, here and in the app (the user, the same day): a click hits all of it, and Chrome and Firefox draw square corners around a round button. Considered: round buttons of our own, which would need every state drawn again. |
| Choices without a card | The lengths on the ban page: see [below](#the-lengths-of-a-ban-buttons-with-a-frame-around-button-and-text-2026-12-23). |
| Agreed | By the user on 2026-12-19. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Searches, messages, and the invitation: small differences settled (2026-12-19)

| Point | Decision |
|---|---|
| Labels of a search | Those of every field: 15 px in medium weight. Here they were 17 px and semibold, in the app bold. The other themes keep them bold, as they stand on the page's band. |
| "No matches …" | The sentence stands 12 px under it, as under every heading (before: 4 px here, and on the app's match list). |
| A title's sentence | What follows it stands 32 px below, in the app too (before: 24 px), in every theme: e-mail notifications, deactivated teams, reactivating a team. |
| A message | Its facts stand on the page's tint with the corners of a small card, 12 px under the subject, in a label column of 48 px. Here they touched the subject, and at 320 px the word "team" after a team's name was cut into letters. |
| The invitation | "Note to …" is three lines high, 32 px under the list, and 24 px above the buttons, as in the app (here: 192 px high, 12 and 8 px). |
| Team color | The choices stand 8 px under their label, as every field; here they touched it. |
| Red action | Under a message and a match it starts at the left edge when it wraps, here too; under a message in the app the buttons stand 12 px apart and Delete 24 px, as everywhere (before: 32 px). |
| Menu | In the app every page marks its section: inviting, banning, lifting a ban, the team invitations with their answers, and removing a member did not. |
| Breadcrumb, record | In the app's Daylight the page's own name is bold, and a record starts at its card's padding (before: 12 px lower), with the note 12 px under it. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `tests/Application/MenuSectionTest.php`, `design/_tools/test_sections.mjs` |

## Replying, the admin's fields, and the player list: small differences settled (2026-12-19)

| Point | Decision |
|---|---|
| Replying | In the app "Replying to …" has the sender's picture or initial, as here, and stands 32 px above the form (before: 24 px), in every theme. In both, the arrow stands beside the text; with a long subject on a phone it took a line of its own. |
| Admin's fields | The sentence "Only admins see and change these fields." is muted in the app too, in every theme, and stands 24 px above the first field (before: 16 px there, 36 px here). The sentence above the fields of a server follows the same rule. |
| Match type | Its hint stands 8 px under the choices, as every hint; here it was 24 px. |
| Player list | The ratings end at the right edge, as every number; here they stood at the left of their column. |
| Searches | Fields and button are one height, 52 px, as in the app; here the fields were 48 px (50 px on desktop). In the app the form stands 4 px under "Search players" and "Search matches", as here (before: 8 px), in every theme. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_sections.mjs`, `design/_tools/test_teams.mjs`, `design/_tools/test_pages.py` |

## Notices, "Online now" with servers, and deactivated teams: small differences settled (2026-12-21)

Compared with pages rendered from the test database, as the development data has no deactivated
team, no removed member, and no server with players.

| Point | Decision |
|---|---|
| Notices | In the app no notice showed its edge, in any theme: a stronger rule made it transparent. Now each kind has its theme's edge; the symbol is as large as its text needs, 1.25em (before: 24 px), in every theme; in Daylight the corners are 14 px, as here. |
| Match entered late | The note on the match page has the clock of its tag in the app too. |
| "Deactivated" | In Daylight the framed tag has the shape and weight of the other tags (before: rounder). |
| Online now | In the app the team stands beside the name, as here (before: on a line of its own), so a card has one or two lines; a card stays at least 44 px high. No line above "Updated …", and the green dot is as large as here. In every theme. In Daylight "nobody playing" and "no answer for 18 min" are muted. |
| Online now, here | The groups have as much room above their line as below, as in the app (before: 16 px more above). |
| Your team | In Daylight the card has the padding of the news beside it. Here "Leave {team}" is as wide as its words, 12 px under the sentence, as in the app (before: as wide as the card, 24 px). |
| Lists | A sentence in place of a list ends at 60 characters in the app too, in every theme. Here "Last rating" stays on one line on phones. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `tests/Application/MatchShowPageTest.php`, `design/_tools/test_sections.mjs` |

## Loading, offline and error states: small differences settled (2026-12-21)

Compared: "Your team", "Online now", the actions and invitations of a team, and the unread count
when they load or fail, a refused match and team form, deactivating a team, sending a message,
the five notices on a player's page after "Send invitation", and the views of referees and admins,
filtered match lists, empty lists, and a match with as many teams as allowed.

| Point | Decision |
|---|---|
| Field with an error | In the app its line is 3 px, as here (before: 1 px), and the message has the symbol, the size and the weight it has here, in every theme. In Daylight the field has the pale red ground. |
| Refused name | The title and the breadcrumb keep the name the team or player has. In the app they showed the refused one: "Edit Leffler-Stark" for another team's name. The field keeps what was typed. |
| Nobody online | The app has the sentence decided on 2026-10-27, with the link to the list; "Nobody else is online right now." when the viewer is alone, added by the browser, as the list is the same for everybody. |
| Grey dot | In Daylight it has its ring in the app too. |
| Long names | A name without a space breaks in the breadcrumb's links, here and in the app; before, the page got wider than a phone. |
| Notices | In the app a red notice stands 32 px above what follows, as the other kinds (before: 24 px), with its symbol at their height, in every theme. |
| Initials | In the app a player's initial is 16 px in a disc of 36 px, as here (before: 18 px in a table, 22 px in a title; 32 px discs in "Online now"), in every theme. |
| Match form | "Remove team N" stands 16 px under the hint above it in the app too (before: 40 px), in every theme. Here the teams stand 32 px apart, as every part of a page (before: 24 px). |
| Match deleted | In the app the notice stands 32 px under the title's sentence, as here (before: 16 px), in every theme. |
| Form buttons | Here they stand 32 px under the form's last part, as every part of a page and as in the app (before: 40 px). |
| Account menu, e-mail kinds | In Daylight the menu's corners are 12 px (before: rounder), and the kinds of e-mails are as bold as here. |
| Online groups | In Daylight the server's name is 16 px and its count smaller, as here (before: 17 and 15 px). |
| No news yet | The app has it now too, as decided on 2026-10-27; before, the whole part was missing. |
| No invitations | In the app the sentence stands on the page, as here (before: in a card). |
| No matches yet | Here it stands in a box on the player's page too, as on the team's and in the app. |
| Search matches | "(optional)" is muted in the app too, in Daylight; other themes keep their full ink, as their page's ground can be dark. |
| Checks | `tests/Form/FormThemeTest.php`, `tests/Application/TeamEditPageTest.php`, `tests/Application/UserFormPageTest.php`, `tests/Application/OnlineNowServersTest.php`, `tests/Application/HomePageTest.php`, `tests/Application/TeamInvitationListPageTest.php`, `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_sections.mjs` |

## Tablets: small differences settled (2026-12-21)

Compared at 768 and 1024 px: the home page, lists, team, player, match, news, and the forms.

| Point | Decision |
|---|---|
| Recent matches | In the app the table is 0.95rem, as here, and the entry's date may take two lines (before: 17 to 18 px, one line). At 768 px a player's table no longer scrolls sideways, and team names keep their words. All columns start on the same line. Every theme. |
| Header | In Daylight it is 76 px high from 768 px on and 64 px on phones, as here (before: 76 px only from 1024 px, and 60 px for visitors). |
| Home, latest results | The label stands as far from the date as in the match list (before: 4 px). Every theme. |
| Forms with a picture | 24 px under the picture, as before every field (before: 12 px in the app). Every theme. |
| Pending invitations | "No pending invitations." is as large as the other sentences in place of a list. Every theme. |
| Menu, here | Between 1024 and 1280 px its entries stand closer, as in the app; "Server Tracker" took two lines. |
| News, here | A gap between the paragraphs of an entry, as on the home page and in the app. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_sections.mjs` |

## Footer: the zone is a small line with a blue link (2026-12-21)

| Point | Decision |
|---|---|
| What | "Times in Europe / Berlin (UTC+2) · Change" is 15 px (`--text-sm`), and "Change" is blue as any other link. Before, the reference had body size, and the app a dark link. |
| Why | 15 px is the size for side notes, and the line stays on one line at 320 px. On the white band a link needs no look of its own. |
| Asked | Three AI-played experts (design, accessibility, frontend): all for the blue link; two for body size, one for 15 px. No option fails WCAG 2.2, by the accessibility role's account. |
| Agreed | By the user on 2026-12-21: small, link blue. |
| Other themes | The link keeps the ink of the page band: its link colour is not sure to be readable there. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_sections.mjs` |

## The lengths of a ban: buttons with a frame around button and text (2026-12-23)

| Point | Decision |
|---|---|
| What | In Daylight the focus frame goes around the round button and its text, with round corners. Before, it had square corners around the button alone. It ends with the text, as far as a click hits. |
| Considered | The frame as before, and one around the whole line: on a desktop that is over 1100 px long, most of it nothing to click. |
| A dropdown instead | No, the six buttons stay. Three AI-played roles, asked apart (form design, accessibility, a league admin), all chose them on phone and desktop: a ban is rare, public, and cannot be changed, only lifted, so every length and the choice should be in view. For the dropdown: the page is 200 to 300 px shorter on a phone. |
| "Last day" | Without "optional", in every theme: "Until a date" needs the day, and the other lengths ignore it. All three roles found the word misleading. The field stays in view, and the words under it say when it counts. Considered: showing it only with "Until a date", as the league admin wished; the accessibility role advised against it, since a screen reader does not always announce a field that appears. |
| Sources | None has a rule for six choices. [GOV.UK](https://design-system.service.gov.uk/components/select/) calls a dropdown a last resort; the [Nielsen Norman Group](https://www.nngroup.com/articles/listbox-dropdown/) has round buttons for up to 5 choices, and a dropdown or a list from there on. |
| Agreed | By the user on 2026-12-23. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `tests/Application/UserBanPageTest.php` |

## The way to the bans: from the players (2026-12-23)

| Point | Decision |
|---|---|
| What | "Bans" stands below the list of players, on every page of it and under a search, as "Deactivated teams" does on the team list. In the app the amber notice of a banned player ends with "All bans". Every theme. Before, nothing led to `/bans`. |
| Asked | AI-played roles: a designer for navigation, an accessibility expert, and three league people played by one AI (an admin, a team captain, a newcomer). None wanted it in the main menu, since the list is often empty. For the players' page: the designer, the accessibility expert, the admin. For the notice: the accessibility expert, the captain, the newcomer. |
| Where on the page | The roles named the top, below the search or the introduction; they did not see the place below the list. The user chose it. |
| Not in the footer | A lone "Bans" beside the time zone moves with the zone's name and stands next to "Change". Under the heading "League" it would be the only link. To be looked at again with the pages Rules or FAQ; the footer here keeps its groups as the aim. |
| Readable in every theme | Links in a notice take the darker brown in "Cream" (6:1; before 4.2:1). A link below a list has the colour for links on the page, also "Deactivated teams"; the card's blue was too dark there in "Sky Blue", "42" and "6x7" (2.1 to 3.4:1). |
| Agreed | By the user on 2026-12-23. |
| Checks | `design/_tools/test_pages.py` (`PlayersTableTest`), `UserListPageTest`, `UserBanPageTest`, `tests/e2e/theme_contrast.spec.ts` |

## The end of a ban: said before it is sent (2026-12-23)

| Point | Decision |
|---|---|
| What | On the app's ban page a sentence above the buttons names the end of the chosen length: "The ban ends **Wed, 6 Jan 2027, 19:08 UTC+1**.", or "The ban has no end." It is in the viewer's zone and changes with the choice and the day. Every theme. The reference has no ban page yet. |
| Considered | The end day beside every length ("2 weeks until 6 Jan 2027"), and nothing, as before. |
| Asked | Three AI-played roles, asked apart. Form design and accessibility preferred the days beside the lengths, both with medium certainty: in view while choosing, no script. The league admin was sure of the sentence. |
| Why the sentence | A day alone misleads: "1 month until 23 Jan" looks as if it covered a match that evening, but ends at the time of sending. And only the sentence says that a ban until 31 January ends on 1 February at 01:00 in Berlin. |
| Nothing to say | Without a length, with "Until a date" without a day, with a half-typed year or a day before today, no sentence stands there. |
| Screen readers | They hear the sentence half a second after the last choice, so arrow keys do not read out every length. The time moves on every minute without being said again. |
| Price | A small script; without JavaScript the sentence is missing. The words under "Last day" stay for that. The months are counted in the browser too, as on the server; tests hold both to the same ends. |
| Agreed | By the user on 2026-12-23. |
| Checks | `tests/e2e/ban_end.spec.ts`, `tests/Application/UserBanPageTest.php`, `tests/Enum/BanLengthEnumTest.php` |

## Match list in the app: bold headings and winner (2026-12-23)

| Point | Decision |
|---|---|
| What | As here: the headings of the match list are bold like those of every table (agreed on 2026-12-18; this list was left out), and the winner's name is extra bold. The fold "What do the rank images mean?" has the blue of a link (before: a darker one). |
| Cost | At 320 px a few long winners' names wrap once more; from 375 px on the list keeps its length. |
| For the app | `themes/_daylight.scss`, Daylight only. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## Links under the mouse, and two gaps (2026-12-23)

| Point | Decision |
|---|---|
| Links on the page itself | In the app they get darker under the mouse, as every link. Six places had their own colour and had lost it: "All news", "Bans" and "Deactivated teams" below a list, "Show all" of the two searches, the months of a year, and who entered a match. Themes with a colour of their own for links on the page (Sky Blue, 42, 6x7) keep it under the mouse. |
| Their underline | It stays 1 px thick under the mouse, as in the app (here: 2 px before). Of four AI-played roles three preferred 2 px, each with medium certainty (interface design, accessibility, a captain with deuteranomaly: a sign that needs no colour), a veteran hardly cared (1 px is calmer in lists). The user kept the app's on 2026-12-23. The trail and buttons without a frame ("Cancel") do get 2 px, in both. |
| Red button | Here a red button that is a link kept its white text only until the mouse came, then it was blue on red. The app was right. |
| Match form | "Players" stands 16 px under the colours in the app, as the other fields of a team (before: 24 px). Every theme. |
| Team description | It ends with its text in the app; the last paragraph added 8 px to the card's padding. Every theme. |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `tests/e2e/theme_contrast.spec.ts`, `design/_tools/test_cards.mjs` |

## No words below 14 px (2026-12-23)

| Point | Decision |
|---|---|
| What | The rule is from the start ("small print not below 14 px"); some words missed it. In the app: "Entered 85 days after the match" (was 12.8 px, Daylight only) and "1200 → 1225" on the match page (13.6 px, every theme). Here also the tags, "You", "Your team", a player's team and place under "Online now", "team" beside a name, the change under a match on phones, and "2 h ago" in the team list; the app had these at 14 or 15 px. |
| Not words to read | The initial of a picture, a number in a pill, and "New" in the message list, which is 12 px by [an earlier decision](#news-and-messages-in-the-app-small-sizes-2026-12-18). |
| Checks | `design/_tools/test_cards.mjs` (every page here), `tests/e2e/daylight_pages.spec.ts` |

## The ban pages (2026-12-23)

| Point | Decision |
|---|---|
| What | The pages of the app now stand here too: banning (`player-ban`, sent empty `player-ban-error`), the banned player's page for everyone (`player-banned`), for themself (`player-banned-self`) and for the admin right after (`player-ban-placed`), a second ban (`player-ban-already`), lifting (`player-ban-lift`, `player-ban-lifted`), and the list (`bans`, `bans-none`). An admin's view of any player has "Bans" below the admin comments (`player-admin`). |
| Words | The app's, unchanged. One is only in the app: for a captain, "They are the captain of … and stay captain." replaces "They stay on their team …". |
| Form | As the other pages here, not measured from the app: a ban is asked for in a box of 48rem like deactivating a team, the state is a tag as "Official" is, the list looks like the news. |
| The app | Aligned the same day. The ban form (before: 1216 px on a desktop) and, on a player's page, the boxes for admins are 48rem wide. The state of a ban is 14 px (before 12.8), in Daylight with the corners of "Official", framed like "Deactivated" once the ban is over. A chosen button has the colour of the theme, not the browser's blue. "Bans" has the lede of a list page. No 16 px more below the text of a ban; "Last day" stands 20 px under "Choose how long." too. In Dark, "Ended" and "Lifted early" were not readable (1.5:1). |
| Footer | "Bans" in the group "League" leads to the list. |
| Agreed | That the pages come here as the app has them: by the user on 2026-12-23. |
| Checks | `design/_tools/test_pages.py`, `design/_tools/test_players.mjs`; for the app `tests/e2e/daylight_pages.spec.ts`, `tests/e2e/theme_contrast.spec.ts`, `UserBanPageTest`, `BanListPageTest` |

## One quiet sentence on an empty list, and buttons in sentence case (2026-12-23)

| Point | Decision |
|---|---|
| Why | Found while looking at the app's pages without a page here (news entry, season, servers, the pages that ask first, the error pages). They keep the rules on widths and font sizes. |
| Empty lists | As `.empty` here: one muted sentence on the page, no box. In the app "Bans" and "Messages" had a grey box with the sentence in its middle, "News", "Matches" and "Server Tracker" plain dark text. "Messages" has no empty page here and follows the others. Every theme (`.page-empty`). The season page mutes its two sentences on a card. |
| Their sentences (2026-12-27) | "No news yet." and "No servers yet.", as "No matches yet." and as the home page says here; in the app they were "No news entries found." and "No servers found.". An empty message folder says "No messages here." (before "No messages to display"): the other folder may hold some, and deleted ones make "yet" wrong. |
| Words | Buttons and headings are written like sentences: "Save changes", "Create match", "Delete message", "Leave team". The first is from here; most of the app's buttons were already ("Delete player", "Add server"). "Leave Team" was in capitals here too. The page names "Server Tracker" and "Home" keep theirs. |
| Checks | `EmptyListPageTest`, `SentenceCaseTest`, `tests/e2e/daylight_pages.spec.ts` ("a list with nothing in it says so without a box"), `design/_tools/test_pages.py` |

## The server before it is deleted (2026-12-23)

| Point | Decision |
|---|---|
| What | "Delete server from the list" shows the row of the server list: on phones owner, address and last update stand under the name, the number of players beside it. Before, five columns ran 337 px out of view at 320 px, so an admin deleted without seeing who plays there. Every theme. |
| Also looked at | Pages without a page here, by the written rules: join, leave, remove a member, edit a server, and the e-mail pages behind a link (confirm, change address, turn off, link ended). Nothing to change. |
| Checks | `ServerListPageTest`, `tests/e2e/min_width.spec.ts` ("a long server name leaves the players in view at 320 px") |

## Pages from the database, and written text (2026-12-24)

| Point | Decision |
|---|---|
| Pages from the database | Rules, FAQ, Links and Contact come from the old website's page editor. In the app such a page had no title, was called "static" in the browser, and its text stood unformatted on the page. Now: its title, then its text on a card, as `.cms-text` here; without a text, "Nothing on this page yet." The text's own headings go below the title, as in the news. |
| Written text | In the app a list stood right against the paragraph after it (0 px), and its marks hung out of the text. Now 0.75em between all parts and an indent of 1.25em, as here. News, team descriptions, reasons of bans, pages from the database; every theme. |
| Here | "News" had the browser's own indent (40 px), and so had numbered lists in a team's description; now 1.25em everywhere. |
| Code | A long line wraps in the app; on phones a card cut it off, and in the news it ran out of view. |
| Quotes | A quote (`>` in Markdown) has a line of 4 px at its side, here and in the app; before, it looked like any other paragraph. The line is 55 % of the text's colour, at least 3:1 in every theme. A tinted box was turned down: less contrast, harder to read (the user, 2026-12-24). |
| Checks | `StaticPageTest`, `tests/e2e/daylight_pages.spec.ts` ("in written text a list keeps its distance to what follows, and its marks stay inside"), `tests/e2e/theme_contrast.spec.ts` ("a quote has a visible line at its side"), `design/_tools/test_sections.mjs` |

## Headings in the boxes of the dark themes with white cards (2026-12-24)

| Point | Decision |
|---|---|
| What | In 6x7 and 42 the title of a news entry on its own page and before it is deleted, the headings in its text, and "Members" under "Edit team" were white on white. A box now sets the colour of its headings, not only of its text. |
| The preview of a description | In both themes a black box on the white card, its note and the words about a picture hardly readable; in Skyblue the note had 4.4:1. Now a light shade of the card it stands on; Daylight keeps its own. In Daylight the text of the preview stood 32 px below the note and had 24 px of room above; now 8 and 16 px as here. |
| Error pages | "Return to Home" stands right on the page and was too dark there in 6x7 (2.1:1), 42 (2.5:1) and Skyblue (3.4:1); it takes the colour such links have elsewhere. |
| Also looked at | Every heading on 27 pages of the app in both themes. |
| Every text | On 28 pages in all twelve themes nothing else is below 4.5:1 (3:1 for large text), text right on a patterned page included. |
| Checks | `tests/e2e/theme_contrast.spec.ts` ("a heading in a box is readable"), `tests/e2e/daylight_pages.spec.ts` |

## Corners (2026-12-24)

| Point | Decision |
|---|---|
| What | Four steps: 22, 12, 10 and 8 px (`docs/design/daylight.md`, "Corners"). In the app the color choices, a team's initials and the text in the preview went from 8 to 10 px: beside the fields they looked slightly sharper. Here choice cards, the bar of tabs and the preview went from 14 to 12 px, page numbers from 10 to 12 and the chosen tab from 10 to 8. |
| Considered | The app's corners as before, and this reference's as before (14 and 10 px). Four AI-played experts (visual design, design systems, frontend, accessibility), each asked alone with neutral pictures, found the reference slightly more coherent, for the color choices beside the fields; three saw no difference in how natural it looks, and all called it of little weight for users. Each sketched a mix without 14 px, which is one more step close to the 12 px of the buttons. The user chose the mix. |
| Also | Notices, the facts of a message and the players online went from 14 to 12 px too, here and in the app; here also line-ups, the list of a picker and the menu under "More" (the user, the same day). No 14 px is left. A team's own picture keeps the 22 px of the head. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("the corners go with the size"), `design/_tools/test_corners.mjs` |

## "Members" under "Edit team" stands in line (2026-12-24)

| Point | Decision |
|---|---|
| What | Here as in the app (the user, 2026-12-24): the players' pictures start under the heading (before: 10 px further in), on phones "Captain" stands right under the name (before: 6 px further in), and the sentence has 16 px above and 8 px below (before: 28 and 32 px, the sum of two rules that nobody had chosen). |
| The app | Unchanged. |
| Checks | `design/_tools/test_sections.mjs` ("under \"Members\" pictures stand below the heading") |

## E-mail notifications: the sentence above the address (2026-12-24)

| Point | Decision |
|---|---|
| What | "Off. Enter your address, …" stands 24 px above the field, as every sentence above a field (see "Admin's fields"; before: 16 px in the app). Every theme. |
| Also looked at | "Team invitations" and "New message", beside their pages here at 375 and 1100 px: nothing to change on the forms and lists. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("the state of the e-mails stands 24 px above the first field") |

## The room above the footer (2026-12-24)

| Point | Decision |
|---|---|
| What | 64 px between the last thing on a page and the footer, here and in the app, in every theme. In the app it was 32 px under forms and most lists, 51 under the players, 64 where a card or a table came last: that one's own distance was added. Here it was 96 px, and 104 under forms. |
| Why | 64 px is twice the distance between two parts, so the footer stands clearly apart; 96 px is mostly more to scroll on a phone (the user chose it from pictures of 32, 64 and 96 px). |
| Exception | While a form says something under its buttons ("Sending…"), 8 px more here. |
| Checks | `tests/e2e/daylight_pages.spec.ts` and `design/_tools/test_sections.mjs` ("the footer stands 64 px under the page") |

## The page uses the width it has (2026-12-24)

| Point | Decision |
|---|---|
| What | The app as here, in every theme (the user, 2026-12-24): header, content and footer grow with the window up to 1216 px, with 16 px free on each side and 32 px from 768 px on. The app stepped through fixed widths before and left up to 148 px empty on each side: at 1240 px the content had 960 px, now 1176; at 1000 px 704, now 936; at 740 px 608, now 708. |
| Gain | At 740 px the match list has room for "Rating after" and "Change". |
| Unchanged | Phones, and windows from 1280 px on. Forms and running text keep their own maximum. |
| Followed | The matches on a player's or team's page show their five columns from 688 px of room on (before: 640), as they need about 680. No page had such a width before. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("use the width up to 1216 px", "fit their box at every width") |

## The marks of a list in a news entry (2026-12-24)

| Point | Decision |
|---|---|
| What | On the home page here the lists in the news had hollow marks: the entries are a list themselves, and a browser gives an inner list another mark. Now filled, as on the news page and in the app. |
| The app | Unchanged. |
| Checks | `design/_tools/test_sections.mjs` ("a list in written text has the same marks on every page") |

## A team's name beside its buttons (2026-12-24)

| Point | Decision |
|---|---|
| What | The buttons stay beside the name while 20 rem are left for it, as here; a longer name wraps there (the user, 2026-12-24). |
| Considered | The buttons below as soon as the name does not fit on one line: between about 850 and 940 px "Captain Team" then keeps one line, but the longest name has its buttons below on wide screens too. The user kept the layout of this reference. |
| The app | 8 px between name and buttons as here (before: 32 px), so at 900 px rank and members stay on one line. Daylight only. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("rank and members stay on one line") |

## A long callsign in a player's card and an invitation (2026-12-24)

| Point | Decision |
|---|---|
| Problem | A callsign can have 31 characters without a space. In the head of a player's page and after "invited by" it did not break: at 320 px the card cut "xX_ThunderPyramidTeleporter_Xx" off, here and in the app. In the app's "Online now" a piece that did not fit a card made the page scroll sideways. |
| What | The rule of the roster ("Roster: 17 members and a long callsign") in these places too: the seams first, the middle of a word only when a piece does not fit. The inviter's callsign stays whole while it fits a line of its own. |
| Unchanged | A chosen player in a form ("To", "Players") is cut with "…", as before. |
| The app | The same, in every theme. |
| Found while checking | After a refused empty name, the picture box of the app's Edit page had no initials; it now keeps those of the stored name. |
| Checks | `tests/e2e/min_width.spec.ts` ("a long callsign stays inside its card"), `design/_tools/test_sections.mjs` ("a callsign of 31 characters"), `tests/Application/TeamEditPageTest.php`. |

## The message list's lines and the sort arrow in the app (2026-12-24)

| Point | Decision |
|---|---|
| Message list | As here: the lines between read messages end 16 px before the list's edges, as in the tables; the tint and bar of an unread message still reach them. Pictures and text stand 4 px further in. Before, every line ran to the edge. Daylight only. |
| Sort arrow | As here: an icon of 16 px, 3 px after the word (before: a thin character from the font). In every theme. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("the lines between read messages"), `tests/e2e/team_sort.spec.ts` (the arrow's direction and place). |

## A guest's Login button in the app (2026-12-24)

| Point | Decision |
|---|---|
| What | On wide screens it ends with the page's content, as here. An empty box after it took the room of a gap, so it stood 16 to 24 px too far left. Daylight only; phones and tablets were right. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("a guest's Login button ends with the page's content") |

## A fun match's tag (2026-12-24)

| Point | Decision |
|---|---|
| What | Only "Fun match", as in the app (the user, 2026-12-24). Here it said "Fun match · unrated". |
| Why | On a phone the long tag took a line of its own, so every fun match was taller. |
| Price | The tag no longer says why the rating is empty; only the form for a match does ("ratings stay untouched"). |
| Checks | `design/_tools/test_pages.py` (`FunMatchTagTest`) |

## The text of a message in the app (2026-12-24)

| Point | Decision |
|---|---|
| What | As here: a message's text is 18 px on every width (before: 17 px on phones), and "An automatic message from the league; …" has the size of the page's text, not the small one. Daylight only. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("a message is read at 18 px") |

## The states of the reference compared with the app (2026-12-24)

| Point | Decision |
|---|---|
| What | The states without data in the development database were compared too, from the pages the PHP tests make: matches of three and four teams, a match without results, invitations and their notices, bans, e-mail notifications, a silent server. |
| Changed | "30-minute" in the sentence about Activity stays on one line, here and in the app (every theme). |
| Unchanged | The menu's narrower gap between 1024 and 1280 px in the app (16 px, here too since 2027-01-01): with an account at its end it keeps every entry in one row. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("30-minute" stays on one line) |

## Headings of number columns stand over their numbers (2026-12-24)

| Point | Decision |
|---|---|
| Problem | In the app the headings of "Record against each opponent", of the list under the rating line, and of "Rating" in the lists of matches stood at the left of their column, 6 to 45 px from the numbers at its right. The rule for every table head was stronger than the column's own. |
| Now | They end where the numbers end, as here. Every theme. |
| Here | "Rating" in the matches of a team and "Their rating" on a player's page stood at the left with their values; they end at the right edge as every number does. |
| The rating line in the app | The days it runs over stay on one line ("7 Apr to 9 Dec", every theme), and the heading of its list is as large as the rows on phones too (Daylight). Both as here. |
| Checks | `tests/e2e/table_wrapper.spec.ts` ("the heading of a number column stands over its numbers"), `tests/e2e/daylight_pages.spec.ts` ("the days a rating line runs over"), `design/_tools/test_sections.mjs` |

## The bin on Delete; Reply to all (2026-12-24)

| Point | Decision |
|---|---|
| Bin | In the app it is as large as its text needs, 1.25em, as here (before: 18 px beside 17 to 18 px text). Every theme. The text sets a button's height, not the symbol, so Delete is as high as Edit beside it (before, 2 px higher in the other themes; here 0.09 px). |
| Reply to all, here | The invitation as a message had the button though only one player got it; it shows only when someone else took part. The app was right. The team page's address stands on the line after its sentence, as the app writes it. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("the bin on Delete"), `design/_tools/test_pages.py` |

## App pages without a page here (2026-12-25)

| Point | Decision |
|---|---|
| What | Seasons, Server Tracker, News (one entry, add, edit, delete), deleting a player and entering a team were checked against the rules, since no page here shows them. |
| Headings | Short headings with a title ("#", "W") have no dotted line, as here (every theme). The line belongs to times, where a tap shows UTC. |
| Page that asks first | Where only Cancel is left (a captain cannot be deleted), it stands 20 px under the sentence as every button there (before: 32 px). The news entry above the question has the padding of the box under it (before: 16 px and 24 px). Daylight. |
| Checks | `tests/e2e/daylight_pages.spec.ts` |

## The league's own texts (2026-12-25)

| Point | Decision |
|---|---|
| What | Admins write the welcome text, the rules, the FAQ, and the other pages in the app, in Markdown with a preview. |
| The way in | "Edit" on the page and an overview, "Pages" in the account menu; no admin area. That is close to the old bzowl, which the admins know (the user). |
| Footer | One row of links to the pages with a text takes the place of the two groups "League" and "Community": Rules and FAQ first, admins also see the empty ones (the user). Bans, the server tracker, and the forum are no pages of the league's own. |
| An old text | It stays as it was. At the first edit the admin writes it anew, with the old text beside the field (the user). |
| Two admins | The second one keeps the typed text, sees the other one with its new and gone lines, and replaces it on purpose. |
| Asked | Independent design, Symfony, and frontend reviewers approved the plan and its pictures before the code. |
| Pages here | `pages`, `rules`, `rules-admin`, `rules-edit`, `rules-edit-first`, `rules-edit-conflict`, `home-admin`, `home-text-edit` |
| Checks | `tests/e2e/static_page_edit.spec.ts`, `min_width.spec.ts`, `theme_contrast.spec.ts`, `design/_tools/test_pages.py` |

## Every page that asks says what happens (2026-12-25)

| Point | Decision |
|---|---|
| For the app | Joining, leaving, and deleting a team, deleting a server and a news entry say "What happens" as `team-deactivate` does; before, "Are you sure …? This action cannot be undone." (the user, after a picture of both). |
| Heading, button | The heading is the question ("Leave Owlbears?"), the button says what it does ("Leave team"; before, "Confirm leave"). |
| Only what is true | Coming back needs an invitation only where the team is not open to everyone; a server loses the match reports only if it has a token; a team's members and open invitations are named only if there are any. |
| Last line | What cannot be undone stands last, in bold, as on `match-delete`. |
| Unchanged | Deleting a player or a message and removing a member already say it in a sentence or two. |
| Shared | `components/confirm_form.html.twig` (`effects`, `final`). |
| Checks | `FormPagesLayoutTest` |

## Managing the league's own pages (2026-12-25)

| Point | Decision |
|---|---|
| What | On "Pages" admins add, rename, and delete pages; under the edit form they read older versions of a text, compare them, and bring one back. |
| Name and address | Two fields, as on the old bzowl: the admin decides whether the address changes. The old one then answers "not found", and the hint says so (the user). |
| "Rules" and "FAQ" | Only their name changes; no Delete. Home has Edit only (the user). |
| Delete | Final, versions included (the user). Its page tells a page with a text written here from one without: only the first can be emptied instead, so only there the tip shows. |
| An older version | Opens in the edit form, in a new tab, so nothing typed is lost. The lines that differ and the current text stand beside it, as for two admins at once. |
| A version of the old website | Can only be read and copied from; the current text stays in the field (the user: bringing it back would be needed a few times at most). |
| Row buttons | 44 px in every theme, on phones under the name. |
| Asked | Independent design, Symfony, and frontend reviewers approved the plan and its pictures before the code, then the user. |
| Pages here | `pages`, `page-add`, `page-add-taken`, `page-rename`, `rules-rename`, `page-delete`, `rules-edit`, `rules-version`, `rules-version-old` |
| Checks | `tests/e2e/static_page_manage.spec.ts`, `static_page_edit.spec.ts`, `min_width.spec.ts`, `design/_tools/test_pages.py` |

## The league's own pages, compared with the app (2026-12-25)

| Point | Decision |
|---|---|
| Headings in a text | In the app as here, in every theme: 24 px above a heading and 8 px below it, so it belongs to what follows (before: 22 px and 13 px). `#` is 1.5 times the size of the text (before: 30 px, on phones almost as large as the title), `##` 1.2 times (here before: 18.4 px beside a text of 18 px), smaller ones as large as the text and bold. |
| Beside the field | 24 px between a field and the box beside it or, on phones, under it, as here (before: 32 px); on the team's edit page too. |
| Footer | 20 px between the links, as here (before: 24 px). |
| Lines under a name | On "Pages" the state of a page ("Text from the old website") looks like the date under it, here and in the app: 14 px, the same line height (before: 15 px beside 14 px). |
| Here | These pages follow the rules of the others, as the app did: 16 px under the title (before: 32 px), forms with plain fields 48rem wide (before: 60rem), the name in a row bold, an error with its icon and a red field, the card of a text with the padding of every card. |
| Welcome text | A heading in it has 8 px below it like the others (before: 13 px, here and in the app). Its preview has the look of the home page, as the note over it says: 20 px headings, muted text (before, in Daylight: 27 px, ink). |
| "Edit welcome text" | Beside the title it moves nothing: the text stays 8 px under the title, as for everybody (before, in the app: 16 px). On phones it stands between the two, 12 px under the title and 16 px above the text (before, here: 8 px each). |
| Old tables | A table with a fixed width gives way to the screen in every written text, the news too. Before, one in the news pushed a phone's page sideways, and in Safari one in the welcome text as well. |
| "Online now" | The number beside a group is 14 px, still smaller than the server's name (before, here and in the app: 13.6 px, missed when the floor of 14 px was applied). |
| Every written text | The 24 px and 8 px hold in news and descriptions too, here and in the app, in every theme (the user, 2026-12-26). Before, a heading in the news stood midway between the part before it and its own: 13 px and 13 px in the app, 16 px and 12 px here. Rejected: 16 px and 8 px, a second rule for shorter texts. |
| Descriptions | `#` in a team's description is an `<h3>`, below "About the team"; it was a second `<h1>` of 52 px in the app, larger than the team's name. Its headings are as large as the text and bold, like those in the news. With 1.2 times, `#` would be 21.6 px under the 22.4 px of "About the team". Here a heading was smaller than its text on wide screens (16.8 px beside 18 px), and in the news too. The hint under the field says "# headings" (before: "### headings"), as on the league's own pages. |
| Checks | `design/_tools/test_league_pages.mjs`, `design/_tools/test_players.mjs`, `tests/e2e/static_page_manage.spec.ts` ("in Daylight"), `tests/e2e/home.spec.ts`, `tests/e2e/daylight_pages.spec.ts` |

## Match page: the date in the head (2026-12-25)

| Point | Decision |
|---|---|
| What | Where the page's content is narrower than 53rem, the date has a line of its own under the type, the length, and the server. From 53rem on everything stands in one line, as before: type, date, length, server. |
| Why | The server writes the date in UTC and the browser makes it the viewer's, a little longer ("23:03 UTC", "00:03 UTC+1"). On phones the line then wrapped and the page moved down by about 33 px. Measured at 46 widths and in five zones: before, the headline moved at 6 to 12 of them, now at none. |
| Order | Only the look changes: screen readers and the keyboard keep type, date, length, server. |
| Rejected | The date first (six simulated players were split 3 to 3 between the two; the type stays in front, as on desktops), the date between the others (three lines), and changing nothing. |
| 53rem | With 43rem, a match of three teams with the server's name still moved beside "Edit". |
| Room | 8 px between the date and the headline, so the dotted line under the date does not lean on it (in one line: as before). |
| Limit | With the text alone enlarged to 150 % or more, the date itself may still wrap at some widths. |
| Asked | A UI designer, a Symfony engineer, and a frontend developer, each on their own (two for this, one for the date first), then the user. |
| Checks | `design/_tools/test_match.mjs`, `tests/e2e/match_show.spec.ts` ("the date in the viewer's zone moves nothing") |

## The same words in the app and here (2026-12-26)

A script looked for the same words on 35 pages of both, at 375 and 1280 px, and compared their size, weight, ink, and line height.

| Point | Decision |
|---|---|
| "Skip to content" | In the app it is there at once, in every theme; before, it grew for 0.15 s from a box without padding, like a button that changes. Here it is the app's button, 8 px from the corner (before: a dark box with an underlined link). |
| Pending invitations | In the app the lines of an entry stand close, 1.35 as here (before: 1.6), so each reads as one, in every theme. Here an entry starts as far from the card's edge as it ends (before: 10 px further in). |
| Choice cards | In Daylight their titles ("Public", "Fun match") are as bold as here and as the kinds of e-mails. |
| Tags, here | "You" is as bold as every other tag, as in the app. |
| Subjects, here | A subject in the list of messages is as large as its sender, as in the app (before: 16.8 px beside 17 and 18 px). |
| Checks | `tests/e2e/daylight_pages.spec.ts`, `design/_tools/test_sections.mjs` |

## Home page: a short "Your team" in one column (2026-12-26)

| Point | Decision |
|---|---|
| What | On phones and tablets (below `lg`) "Your team" shows the name, the rating, the place, "9 won · 2 drawn · 3 lost", "Last match: 1st of 3, not rated", and the link "Rating history and matches" to the team page. The record's large numbers, the rating line, and the last three matches stand there and, from `lg`, beside "Latest results" as before. |
| Why | The block came after the page and grew from 64 to about 1100 px, so "Latest results" jumped out of the picture. Layout shift (CLS, good up to 0.1) at 320 to 1000 px wide: before up to 0.27, without news up to 0.54; the mockup 0.002 and 0.02. |
| Room | 12.25rem, kept while it loads and for a player without a team: one height for both, as the page may not say whether the viewer has a team (it is to be the same for everybody). Enough for a place that wraps under a longer name. |
| Rejected | "Latest results" first (nothing jumps, but one's own team starts at 1408 px instead of 577 px on a 390 px phone, and the columns swap sides on desktops); the same with today's order on desktops (the keyboard would start in the right column); the block without line and matches (still jumps, up to 0.22 without news); a fixed room for the full block (worse, up to 0.75, for a player without a team). |
| Price | The rating line is one tap away on phones and tablets, and for a desktop zoomed in far. |
| Limit | A name of two lines, or a deactivated team with a long name, may still need more room. |
| Asked | A UI designer, a Symfony engineer, and a frontend developer, each on their own: first "Latest results" first, then this one once it was drawn, with the last match and a visible link as conditions. Eight simulated players: this 4.4, "Latest results" first 3.8, before 3.0. Then the user. |
| Checks | `design/_tools/test_pages.py` `HomeShortTeamTest`, `design/_tools/test_sections.mjs`, `tests/e2e/lazy_parts.spec.ts` ("stays in place while it loads"), `tests/e2e/home.spec.ts` |

## Times in the reader's zone (2026-12-26)

| Point | Decision |
|---|---|
| What | Match times and other times of the website stand in the zone the footer names ("Sat 26 Sep, 21:30 UTC+2"), as the app's browser writes them. Before, they stood in UTC above "Times in Europe / Berlin (UTC+2)". |
| Dotted line | A time has it where the app does: a tap there shows the time in UTC. Not in a link. An age has it where a tap shows its time ("last seen 2 min ago"), not beside its own date. Here it is only drawn; nothing opens. |
| Unchanged | What people write keeps its own zone ("Can both captains confirm 19:30 UTC?"), and so does the field "Date and time", which takes UTC. |
| How | The demo data stay in UTC; `reader_times` in `design/_tools/build.py` moves every `<time>` while building. It stops when a time would fall on another day for the reader, since dates stand alone elsewhere. |
| Phones | The column "Played" of the matches was 7rem wide instead of 6.25rem, so the longer time wrapped only once. Since 2027-01-01 phones have no such column: the date stands under the match. |
| One line | "21:30 UTC+2" never breaks; where room is short, the line ends after the date. Before, app and pages could leave "UTC+2" alone on the next line. In the app the browser does it (`localClock` in `assets/lib/local_time.js`), so messages, e-mails, and pages without JavaScript keep a normal space. |
| Head of a match | "Sat, 26 Sep 2026, 21:30 UTC+2" with a comma, as everywhere (docs/design/daylight.md); before, a dot stood between day and time. |
| Agreed | By the user on 2026-12-26: the app's times over UTC, and clock and zone together, both here and in the app. |
| Checks | `design/_tools/test_pages.py` `ReaderTimesTest`, `design/_tools/test_sections.mjs`, `tests/e2e/local_time.spec.ts` ("A date with a clock") |

## Sides without a league team (2026-12-26)

| Point | Decision |
|---|---|
| What | A side of a match may have no league team, only a color: "Red" with its dot, no link (the user, 2026-12-26). |
| Rejected | "Red (no team)" and "Mixed team": longer in every row, and with two such sides in a fun match they say the same twice. |
| Who counts | A team against a color rates only the players, and only with players on both sides. The team keeps its rating, and the match is in no season standings (the user, 2026-10-10). |
| Record | On the team page such a match stands under "Not counted: 9 Dec, against Red"; the note reads "Official matches between two league teams, the ones that move the rating." The player page counts it: "Official matches with two sides, the ones that move the rating." |
| Words | "Only players rated" beside the date in the list. Under the result: "Only the players are rated, as one side has no league team. The match does not count in the season standings." |
| Team links | Underlined on the match page. Before, only the color of the pointer told that a name is a link; beside "Red", which is none, that was a riddle. |
| Form | "Choose a team" is the empty start; before, every side started on the first team of the list. "No league team" follows it. The hint under the colors, "Optional for a league team. Without one, the color is the side's name.", takes the place of "optional" beside the label. |
| No new colors | The dots are those of the team colors. Pictures for protanomaly and deuteranomaly were made; the word is always there. |
| Asked | Independent Symfony and frontend reviewers and a panel of simulated players, with pictures of every page at 390 and 1100 px. Then the user. |
| Pages here | `match-colour`, `match-colour-fun`, `matches-colours`, `match-create-start`, `match-create-colour` |
| Checks | `design/_tools/test_pages.py` `SideWithoutATeamTest`, `design/_tools/test_match.mjs` |

## The title in the browser's tab (2026-12-27)

| Point | Decision |
|---|---|
| What | A page's title says what its heading says: the player's callsign, the team's name, the subject of a message, the result of a match, the question of a page that asks first. The second tab of the team list is "Inactive teams", a search says what was asked. |
| The website's name | Every title ends with it, here "· Owl League", in the app "· BZOWL", added once in the layout. It says whose "Rules" or "player1" a bookmark, the history, a search result, or a link in a chat means. It stands last, so a narrow tab cuts it off first and a screen reader says the page first. The user chose it; seven of eight simulated players and admins (AI roles, not real users) agreed, most of them mildly. |
| Before | In the app every player's page was "Show user", every message "View message", a team "Team: …", and the inactive teams "Teams". Here a match was "Match #20", and the questions had no question mark. |
| Why | Whoever has several pages open, sets a bookmark, or listens to a screen reader knows a page by this title first. |
| Checks | `design/_tools/test_pages.py` `PageTitleTest`; `testTheBrowsersTab…` in `UserShowPageTest`, `MessageShowPageTest`, and `TeamListTabsPageTest`; the error pages in `tests/e2e/error_pages.spec.ts` |

## Players: one team name in one word (2026-12-27)

| Point | Decision |
|---|---|
| Found | In the app a team name in one word, which may have 50 letters, took the room of every callsign on its page: from 962 to about 1100 px they stood letter under letter, and on phones the list ran out of its box. Also without such a name, at 962 px 25 of 50 ordinary callsigns were cut in the middle of a word. |
| Now | A team name may break inside a word, in its column and in the line under the callsign. Beside seven columns the callsign keeps room for nine letters; the avatar keeps its size. |
| Lines | How many lines a name takes is free; a limit of four was rejected (the user). What counts: the list stays in its box, and from the tablet on no word of up to nine letters is cut. |
| Price | Team names wrap more often. Beside a one-word team name callsigns break at their seams ("abelardo." / "kuhic"). |
| Rejected | Only the break in the team name: 15 of 50 callsigns stayed cut at 962 px. Seven columns only from about 1218 px: it takes back the seven columns at 1024 px. |
| Decided by | The user on 2026-12-27, from a gallery with three variants; three reviewers (frontend, design, Symfony) voted 3 of 3 for this one. |
| Open | Other tables with team names are not checked, the opponents on the team page among them. A word of more than nine letters can still be cut at 962 px, and words on phones at 320 px. 9ch is not nine wide letters: a reviewer saw "hammerman" cut in WebKit and none with 10ch; 9ch stays, as in the app. |
| Here | The same fault with written-in names: beside a one-word team name the list ran 244 px out of its box at 320 px and 111 px at 1024 px. A callsign could not break inside a word here, unlike in the app: one of 31 letters without a seam ran 157 px out at 320 px. Now the team name and the callsign may break, and the callsign keeps room for about nine letters (9ch) where team and country have columns, from 60em. That range has six columns here and seven in the app, so the written rule names the columns of team and country. Three reviewers (frontend, design, maintainer) voted 3 of 3 for all three rules; the user left the choice to them. |
| Checks | `tests/e2e/user_list.spec.ts` ("the player list holds …"), in Chromium, once in Firefox and WebKit; Safari on iOS 27.3 in the Simulator (iPhone 17, iPad Air 13-inch), before and after. Here: `design/_tools/test_players.mjs` ("a team name in one word", "a callsign of 31 letters", "a callsign of nine letters"), and the same two devices. |

## What the error pages say (2026-12-27)

| Point | Decision |
|---|---|
| What | Every error page says what happened and what to do next (the user chose these texts). 404: "Page not found", removed or a typo in the address. 403: "Access denied", the account is not allowed to do this, tell an admin if it should be. 401: "Login needed", log in. 500: "An error occurred", "Oopsy daisy, we crashed", try again, then tell an admin what you did just before. |
| Before | "The content you are searching is not available.", "You don't have access to this content.", "You must be logged in to access this content." under "Access denied", and "If you have steps to reproduce". |
| Why | The old texts named the fault, but most gave no next step. "May not" is avoided: it can be read as "perhaps not". |
| Unchanged | The look, "Return to Home", and the joke. |
| For the app | `templates/bundles/TwigBundle/Exception/`; no page here shows them. The 500 page's title in the browser's tab says its heading too; it was "Error". |
| Checks | `tests/e2e/error_pages.spec.ts` |

## The parts of a page as a screen reader names them (2026-12-27)

| Point | Decision |
|---|---|
| What | Headings, regions, tables, and groups of fields were compared on 30 pages of the app and of this reference, and the way of the Tab key on six. They agree but for three names; times are stops of their own in the app only, since they open their other zones. |
| Main menu | "Main", as here. In the app it was "Main navigation", read as "Main navigation, navigation": the role is said anyway. |
| Match form | The teams are a group, "Teams and scores", as in the app. Here they had no name. |
| Match list | No region "Matches" here any more: it repeated the page's heading, and the app has none. |
| Checks | `LayoutNavigationTest`; `design/_tools/test_pages.py` `RegionNameTest` |

## Match tables on phones in Safari (2026-12-27)

| Point | Decision |
|---|---|
| Found | On an iPhone every match table (match list, home, match page, before deleting) ended in the middle of its card, here and in the app: names broke after a few letters or ran into the score. |
| Why | On phones the two rating columns are not shown and had the width 0. Safari takes 0 as "no width given" and gave each a third of the table; Chrome and Firefox do not. |
| What | They are 1 px wide. The names lose 2 px and get the rest of the row in every browser. |
| Checks | `tests/e2e/match_list.spec.ts` (now in WebKit too), `design/_tools/test_match.mjs`; the match list of the app and of this reference on an iPhone 17 (iOS 27.3, Simulator), before and after |

## Match page: map and recording (2026-12-27)

| Point | Decision |
|---|---|
| What | "Server: Owl CTF" and "Map: hix" in the head after the length, "Recording on Owl CTF: 2026….rec" close under the entry line. What is not known leaves no trace. The same for any number of teams. |
| Why there | The map belongs to when, how long, and where. The name of the file is long and of use to the few who ask the operator for it. |
| Rejected | Both below (the map is lost there) and both in the head (four lines on a phone). A UI designer gave 4.5 of 5 for this one, 2.5 and 1.5 for the others. |
| The date | On a line of its own at every width when there is a server or a map. In one line the headline moved at 47 to 50 of 2013 pairs of width and length of a name; so it never does. The head is 34 px higher on desktops then. |
| Match list | Without the map (the user): it is one click away, most older matches have none, and the list moved at 6 to 12 of 41 widths with it, at 4 without. |
| Who sees it | Everyone, the recording too (the user). Its name holds the start, the kind, and the sides. |
| Pages | `match`, `match-3`; `match-late` and `match-6` have neither |
| The server | The report fills it in, and referees choose or correct it. "Server:" stands before the name, as "Map:" does: beside a map, "Owl CTF" alone could be either. A deleted server leaves the match without one, and the page that asks first says so. The recording names the server that reported it, also when a referee corrected the match. |
| For the app | In the app since 2026-12-27. |
| Checks | `design/_tools/test_pages.py` `MapAndRecordingTest`, `design/_tools/test_match.mjs`; `MatchShowPageTest`, `tests/e2e/match_show.spec.ts`, `tests/e2e/min_width.spec.ts` |

## Match form: the map (2026-12-27)

| Point | Decision |
|---|---|
| What | The section "When" is "Time, server, and map". Under the date and the length two lists. "Server" (optional): "Not known", then the servers of the league. "Map" (optional): "Not known", the maps of earlier matches by the alphabet, "Another map…". The last one shows "Name of the map" with "As the game server names it, such as “hix”." A new match starts on "Not known". |
| Why | The list fills itself, so nobody maintains it, and a map is spelled the same way twice. |
| Rejected | A text field with suggestions (two spellings split a map, and not every browser on phones shows the suggestions) and a list admins maintain (work for them, and a new map is missing on the evening it is played). An engineer preferred text, a designer proposed this one, eight simulated league people were split 4 to 4 between text and list; the user chose this. |
| Errors | "Enter the name of the map, or choose “Not known”." and "A map name can have at most 100 characters (this one has 112)." "Another map…" stays chosen, so the field stays in view. |
| Without scripts | Works the same: a style shows the field. |
| Pages | `match-create`, `match-create-start`, `match-create-map` |
| Checks | `design/_tools/test_pages.py` `MapAndRecordingTest`, `design/_tools/test_match.mjs`; `MatchMapTypeTest`, `MatchFormPageTest`, `tests/e2e/match_create.spec.ts` |

## Maps: two names for one map (2026-12-27)

| Point | Decision |
|---|---|
| What | The page "Maps", in the account menu of those who correct matches: every name the matches have, how many matches, and "Count as…". The form asks for the map it counts as; then the row says "Counts as hix" and offers "Count separately", and the row of hix says "Includes hix-2026" and counts both. |
| Why a rule | The matches keep the name the server reported. So "Count separately" undoes it exactly, and matches reported later follow the rule by themselves. |
| Rejected | Renaming the map in all matches (cannot be undone), joining similar names by itself (nobody would know why), and a hint in the match form (one more line for something done once a year). |
| A row of rules | hix-2026 counts as hix, hix as Pillbox: all three are Pillbox. Taking back the second leaves the first. |
| No matches | "0 matches" for a name an import brought, else nobody could take its rule back. |
| Alone | A single map has no button: there is none to count as. |
| Phones | Matches and button under the name, as on "Pages". |
| Pages | `maps`, `maps-counted`, `maps-none`, `map-count-as` |
| Checks | `design/_tools/test_pages.py` `MapsPagesTest`; `MapPageTest`, `MapRulesTest`, `tests/e2e/maps.spec.ts`, `tests/e2e/min_width.spec.ts` |

## Form cards in Safari (2026-12-27)

| Point | Decision |
|---|---|
| Found | In Safari the heading of every form card here ("Admin", "Team 1") stood on the card's frame, not in it. The app was right. |
| Why | The card was a grid. In one, Safari drops the float that takes a legend off the frame. |
| What | The cards here are no grid any more, as in the app. Every distance stays: 16 px under the heading, 24 px between fields, 8 px to a hint. |
| Field for a picture | As high as the other fields here too. It had a padding of its own and was 2 px lower on wide screens. |
| Checks | `design/_tools/test_forms.mjs`; every box of the 19 pages with a form card compared in Chromium before and after at 402 and 1280 px; an iPhone 17 (iOS 27.3, Simulator) |

## A name stays as it is typed (2026-12-27)

| Point | Decision |
|---|---|
| Found | On an iPhone the "To" field of a message began with a capital and offered corrections. The two searches had capitals and spelling switched off, but not autocorrect. |
| What | Every field that takes the name of a player or a team that exists has all three off: "To", "Players" in the match form, "Username" for admins, and the searches of players and matches. Here and in the app. |
| Left as it is | A new team's name, a subject, and a text: there the keyboard's help is welcome. |
| Checks | `tests/e2e/typed_names.spec.ts`, `design/_tools/test_forms.mjs`; "To" on an iPhone (Simulator): the keyboard now starts in lower case and offers no words |

## Date fields on iPhones (2026-12-27)

| Point | Decision |
|---|---|
| Found | On an iPhone "Date and time" in the match form was 28 px too wide and ran out of its card, here and in the app. Its text stood in the middle, and the field was higher than the others. |
| Why | An iPhone draws a date field itself and adds the padding to its width. `min-width: 0` and `max-width: 100%` do not help. |
| What | The field is drawn like the others (`appearance: none`): as wide, as high, the text on the left. The iPhone's date picker still opens. An empty one keeps its height: without a rule it was 26 px instead of 50 px high. |
| Where | "Date and time" of a match and "Last day" of a ban. |
| Checks | `tests/e2e/date_field.spec.ts` and `design/_tools/test_forms.mjs` ask for the rule, as no test browser shows the fault; an iPhone 17 (iOS 27.3, Simulator), before and after |

## The menu on a phone on its side (2026-12-27)

| Point | Decision |
|---|---|
| Found | On an iPhone in landscape the open menu of the app broke into columns: "Players" stood alone on the right. Here it was one list. |
| Why | The list could wrap, and a low screen has no room for every entry. |
| What | One list that scrolls, as here. |
| "Menu" | The open tab has a white ground, here and in the app: the lines between the entries ran through its label while scrolling. In portrait nothing changes. |
| Checks | `tests/e2e/navigation.spec.ts`, `design/_tools/test_account_menu.mjs`; the same places in Chromium, Firefox, and Safari's engine; an iPhone 17 (iOS 27.3, Simulator), before and after |

## To the edge of the screen on a phone on its side (2026-12-28)

| Point | Decision |
|---|---|
| Found | On an iPhone in landscape the header band and the tab bar ended 62 px before each edge, with the page's ground beside them. |
| Why | Safari keeps a page clear of the cut-out unless the page asks for the whole screen. |
| Asked | Four roles played by an AI (visual design, accessibility, maintenance, mobile engineering), each on its own, about three pictures: as it was, to the edge with a band of 76 px, to the edge with a band of 64 px. All four put the last one first; three of them called it largely a matter of taste. |
| What | `viewport-fit=cover`: the bars reach the edge, their content and the page's stay clear of the cut-out (the user, 2026-12-28). So do the open menu, the skip link, and the UTC time of a date. |
| Band | 64 px on a screen lower than 480 px. The page is wide enough there for the 76 px of a tablet, and a phone on its side has no height to spare. |
| Tab bar | Stays as upright, the icon above the word (the user, 2026-12-28). With the icon beside it the bar would be 20 px lower. |
| Only Daylight | The app's other themes do not ask for it. They would get wide enough to trade the burger for a row of links, which takes more height. |
| Checks | `tests/e2e/screen_edges.spec.ts`, `design/_tools/test_account_menu.mjs`; an iPhone 17 (iOS 27.3, Simulator) in both rotations, upright unchanged. Not checked on an Android phone. |

## The size of the text on a phone on its side (2026-12-28)

| Point | Decision |
|---|---|
| Found | On an iPhone in landscape the app showed "League table" and the sentence under the title of the team list about half as big again, the tabs beside them not. Here all of it kept its size. |
| Why | Safari enlarges paragraphs it finds long. This reference had the rule against it (`text-size-adjust: 100%`), the app did not. |
| What | The rule stands in the app too, in every theme. |
| Checks | `tests/e2e/text_size.spec.ts` asks for the rule, as no test browser shows the fault; an iPhone 17 (iOS 27.3, Simulator), before and after |

## Team page: an opponent's name breaks in its cell (2026-12-28)

| Point | Decision |
|---|---|
| Found | In the app an opponent's name stood on one line. On phones the record against each opponent scrolled sideways with ordinary names (93 px at 320 px, 54 px at 375 px), and a name in one word of 50 letters made it wider up to tablets (300 px at 320 px, 53 to 68 px at 768 px). |
| Now | The name breaks in its cell: after a space or its own hyphen, a word in the middle only where it does not fit. With ordinary names and numbers the table fits at 320 px, so W, D, L and the rating change are in view without scrolling. |
| Replaces | For this table, "Tables and every other place keep a team name on one line: the record against each opponent still scrolls at 320 px" of "Match page: long team names (2026-10-31)". The list of matches keeps a hyphenated name on one line. |
| Price | On phones a name of several words takes two or three lines ("Stark and / Sons"), and a hyphenated name that does not fit breaks after its hyphen ("Halvorson- / Gulgowski"). |
| Words | The footer ("8 opponents") keeps the column at about 117 px, room for some 13 letters. A longer word is cut on the smallest phones. Wide numbers (three digits for W, D, L and four for the change) still make the table scroll at 375 px. |
| Then | The footer may take two lines too: see "Opponents: the record fits phones in every theme". |
| Not taken | One line up to a limit of about 28 letters, a longer name breaking: ordinary names would keep the table scrolling on phones. Not built. |
| Decided by | The user on 2026-12-28, from pictures of both ways at 375 px; three reviewers (frontend, design, maintainer) found the break better. |
| Here | Names of several words broke already. A hyphenated name stood on one line and kept the table 52 px wider than its frame at 320 px (13 px at 375 px); now it breaks after its hyphen. The checks of a wide table use the list of matches, which still scrolls at 320 px. |
| Checks | `tests/e2e/long_names.spec.ts` ("the record against each opponent …"), in Chromium, once in Firefox and WebKit; `tests/e2e/table_scroll_region.spec.ts` and `daylight_pages.spec.ts` make the table wide themselves. Here: `design/_tools/test_teams.mjs` ("the record against each opponent fits its frame"), `design/_tools/test_wide_tables.mjs`. Safari on iOS 27.3 in the Simulator (iPhone 17), before and after; the page here looks the same on it before and after, the difference shows under 390 px. |

## A date stays on one line (2026-12-28)

| Point | Decision |
|---|---|
| Found | On phones a date broke inside: "last match 27 / Sep" in the list of teams, and the same on the pages of teams, players, matches, and bans. |
| In the app | A date is a button for its UTC time. A button moves to the next line whole, and only breaks where it is longer than the line. |
| What | The dates here do the same, with the comma or full stop after them. Dates in a link and ages ("2 days ago") are no buttons there and stay as they were. |
| Checks | `design/_tools/test_cards.mjs`, every page at 320, 360, and 402 px |

## The head of a player's card (2026-12-28)

| Point | Decision |
|---|---|
| Buttons | They stand beside the name while it fits on one line, as here, and both on one height. In the app they went below it up to about 870 px, since 20 rem were kept free for any name. A long name still has the line to itself. |
| Room inside | 20 px at the sides on phones and 28 px from 768 px on, as in every other card, here and in the app. Here this one card had 24 px at every width. |
| The app | Daylight only. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("buttons stand beside the name"), `design/_tools/test_cards.mjs` ("the room inside"); an iPhone 17 (iOS 27.3, Simulator), upright and on its side |

## Seasons: the most played maps (2026-12-28)

| Point | Decision |
|---|---|
| Asked | The user: the maps in the figures of a season, and a page of a season here. |
| Drafts | Four layouts on the app's real page at 375 and 1280 px: a table with official, fun, and all matches; a table with all matches only; a list in the card "Season in numbers"; bars. Designer, frontend reviewer, and eight players, two of them with a red-green weakness, all played by an AI, preferred the shorter table; the user chose the one with official and fun matches, which reads like the list of players below it. |
| Which matches | Official and fun matches both count, and every map is listed (the user). |
| Order | Most matches first. Equal numbers share a position and stand by name. |
| Unknown maps | The maps can add up to less than the matches above them; no sentence says so. A season without any known map has no heading either (both the user). |
| The name | A link to the map's matches of this season, since the match list can be searched by map (the same day; before that plain text). A long name breaks inside its cell, so the number stays in view at 320 px. |
| On phones | Position, name, and all matches; "21 official · 4 fun" stands under the name, as for the players. |
| Page here | `seasons`: a running season, and the entry "Seasons" of the menu leads there. Its look follows the app's page, which follows "Seasons and the server list in the app (2026-12-13)". |
| Checks | `tests/Application/SeasonMapsPageTest.php`, `tests/e2e/season_maps.spec.ts` (320 to 1280 px, every theme), `design/_tools/test_pages.py` (`SeasonPageTest`) |

## Matches: a map in the search and in the latest results (2026-12-28)

| Point | Decision |
|---|---|
| Asked | The user: a filter by map in the match list, and maps on the home page. |
| Field | "Map" with "Any map" and each map played, by the alphabet; two names of one map stand there once. The user, out of three drafts at 402 and 1280 px: on phones on a line of its own. Not chosen: Map and When side by side, with the button below them; and no field, only links from the season. |
| Season | A map in the season's table leads to its matches of that season, or the row would say 25 and the list show every match ever played there. When offers a season only while it is chosen, as a month. |
| Heading | "Matches on hix in Summer 2026". No quotation marks: the map is chosen, not typed. |
| Home page | "Map: hix" after the date of each match, in the grey of the date, on phones at the start of the next line. No link: it is a detail there. An unknown map is not mentioned, as on the match page. The user, out of the page as it was, a table of the most played maps, one line of them, and this. |
| Asked about it | Twelve users played by an AI, in two groups: this 3.5 of 5, the page as it was 3.0, the table 2.0, the line 1.9. Their own ideas (the name in dark ink, all on one line without "Map:", "Map: unknown", a sentence with a link) were at best as good; the user kept the draft. |
| Not here | The match list does not name the map, and "Map: hix" on the match page is no link. |
| Pages | `matches` and its search pages, `matches-map`, `seasons`, and the pages `home` |
| For the app | Done with it: `App\Service\PlayedMaps`, `App\Dto\MatchSearch`, `templates/pages/match/_search.html.twig`, `_table.html.twig`. |
| Checks | `MatchesSearchTest`, `MapsInLatestResultsTest`, `test_maps.mjs`; `PlayedMapsTest`, `MatchListSearchPageTest`, `SeasonMapsPageTest`, `HomePageTest`, `match_search.spec.ts`, `season_maps.spec.ts`, `home_maps.spec.ts` |

## Headings with a link beside them (2026-12-28)

| Point | Decision |
|---|---|
| Found | On the home page, here and in the app: "Latest results" stood 9 px lower than "Your team" beside it, and 24 px above its content instead of 12 px. The room that makes "All matches" easy to hit pushed the heading. |
| Choice | The user, of three pictures: the link no longer moves the heading. Not chosen: as it was, and "Your team" moved down to 24 px as well. Four roles played by an AI (designer, accessibility, maintainer, usability), asked separately, ranked them in the same order. |
| Now | 12 px under every heading, with or without a link, in every theme. The target is as tall as before and ends where the content starts. |
| Focus | The frame of the link lies over the card below. Without this the card covered its lower edge. |
| Left as it is | On phones and tablets more room can stand above "Latest results" than above "Your team": it is kept while "Your team" loads. |
| Checks | `tests/e2e/home.spec.ts` and `design/_tools/test_sections.mjs` ("a link beside a heading does not move it", "nothing covers the frame"); every theme in three browser engines; an iPhone 17 (iOS 27.3, Simulator), upright |

## The form for a match here, as in the app (2026-12-28)

| Point | Decision |
|---|---|
| "Team 1" | The heading stands 16 px above its first field again, as decided on 2026-12-17; since 2026-12-27 it was 20 px, by mistake. |
| "Fun match" | Its sentence stays right under the title when the card beside it is taller. At 768 px it stood 12 px lower. |
| Checks | `design/_tools/test_sections.mjs` ("16 px above its first field", "stays under its title") |

## Server list: the row of phones until the columns fit (2026-12-28)

| Point | Decision |
|---|---|
| Found | From 600 px the list showed its five columns, six for admins, which need about 930 px. At 640 and 768 px it scrolled sideways with ordinary values (an admin's by 214 and 156 px, a player's by 127 and 69 px), and the name was squeezed to 56 px, in groups of letters ("Leag / ue / serv / er"). An owner of 31 letters or a long address did the same up to 1024 px. |
| Now | Until the table has 59rem (a window of about 1010 px) the row stays the row of phones: owner, address, last update, and the buttons under the name, the number of players beside it. From there the columns. The name keeps at least 8rem, so beside a long owner or address it is never taken apart. |
| Delete page | The box that asks before deleting is 48rem wide, less than the columns need: it always shows the row of phones. |
| Price | Between 600 and about 1010 px the headings "Owner", "Server", and "Last update" are gone, as on phones. |
| Open | Where the columns show, a long value still makes the table scroll in its frame: an address of 54 characters, an owner of 31 letters, and for an admin at 1010 to 1024 px already a long time zone ("UTC+8:45": 21 and 7 px). A limit for owner and address waits for the user's decision. |
| Decided by | The user on 2026-12-28, from a gallery of today and the proposal at 375 to 1280 px; three reviewers (frontend, design, maintainer) approved both points. The frontend review moved the switch from 58rem to 59rem. |
| Checks | `tests/e2e/server_list.spec.ts` in Chromium, once in Firefox and WebKit; Safari on iOS 27.3 in the Simulator (iPad Air 11-inch), before and after. No page here shows the server list. |

## Match form: the score starts empty (2026-12-28)

| Point | Decision |
|---|---|
| Now | The scores of a new match are empty, as on `match-create-start`. In the app they started at 0. |
| Why | A forgotten score was stored as 0, and two of them as a draw, which moves the ratings of an official match. |
| Forgotten | "Enter the score." at the field and in the summary, beside "Choose a team." Before, a score emptied by hand led to an error page. A real 0 is typed. |
| Decided by | The user, of two pictures. |
| Checks | `tests/Form/Type/MatchResultTypeTest.php`, `tests/Application/MatchFormPageTest.php`, `tests/e2e/match_teams.spec.ts` ("A forgotten team or score") |

## Server list: an address breaks before its dots (2026-12-28)

| Point | Decision |
|---|---|
| Found | Where the list has its columns, a long owner or address made the table wider than its frame: an address of 54 characters by 155 px for a player and 273 px for an admin at 1024 px. It pushed "Last update", and for admins the buttons, out of view for every row. |
| Now | No limit. An address may break before one of its dots, an owner at the seams of a callsign (after "." or "_", before a capital). Nothing breaks while the table fits. No sign is added, the port stays with the last part of the host (".example.org:5154"), and a copied address is exact. An address of numbers stays whole. The line under the name has the same places. |
| Why | People type an address off the list or read it aloud. Broken inside a word ("…league.e / xample.org"), it left them unsure whether a sign is missing; a line that starts with a dot says that the address goes on. |
| Measured | The long address takes two lines at 1024 px and nothing scrolls for a player (an admin's table by 3 px); at 1280 px it stands on one line, as before. |
| Price | Where the table is tight, ordinary values break at their places too: beside the long address "kutch. / braeden", and for an admin with a long time zone ("UTC+8:45") ordinary addresses take two lines from 1010 to about 1140 px ("league.example / .org:5154"). A value without such a place still makes the table scroll: an owner of 31 letters without a dot beside the long address by 171 px for an admin at 1024 px (both from the frontend review). |
| Not taken | A limit that grows with the table: it broke in the middle of a word, also at 1280 px where the address fits. A fixed limit of 14rem: it could split the port. No change: one value pushed columns out for all rows. A limit for the owner on top (the design review) waits; the frontend review found it not worth it yet. |
| Decided by | The user on 2026-12-28. Three reviewers (frontend, design, maintainer) and six players in roles (on a laptop, league admin, owner of a server with a long address, low vision with keyboard, protanomaly, deuteranomaly) voted twice: first 4 for the growing limit, 1 for the fixed one, 4 for no change; with this way, which the design review proposed, 9 of 9. |
| Checks | `tests/Twig/Extension/HostExtensionTest.php`; `tests/e2e/server_list.spec.ts` ("an address breaks before its dots") in Chromium, once in Firefox and WebKit; Safari on iOS 27.3 in the Simulator (iPad Air 13-inch), before and after. No page here shows the server list. |

## Seasons: the page here and in the app (2026-12-28)

| Point | Decision |
|---|---|
| Figures | In the app "Season in numbers" has the word above its number, as here and as every record of a team or player (`.stats`). Before, this one place had the number first, smaller and lighter. |
| Head | 8 px under the title and between its lines, as under every title (before: 16 and 12 px in the app). |
| Previous season | Starts at the edge of the page in every theme (before: 12 px further in). In Daylight it is a blue, bold link as the past seasons below it. |
| Columns here | As in the app since 2026-12-13: wins, draws, losses and rating have 6.5rem each from 1024 px on, every other number is as wide as its heading. Before, the browser shared out the free width: "Points" stood far from the rating, and W, D and L close together. |
| Names here | Lines of a long name stand 1.3 apart, as in the app; the card of the figures has the room of a card without a title (`1.1rem 1.25rem`). |
| Checks | `tests/e2e/season.spec.ts`, `design/_tools/test_sections.mjs` ("the page of a season"); an iPhone 17 (iOS 27.3, Simulator) |

## The room in the footer (2026-12-28)

| Point | Decision |
|---|---|
| What | 24 px above and below what the footer says, at every width, here and in the app's Daylight theme. Before: 32 px here, 16 px in the app. |
| Why | With 16 px the theme select stands close to the edge of the window, on phones to the tab bar. 32 px is much for three small things on a phone. |
| Decided by | The user left it to eight roles played by an AI, each asked alone with the same pictures of 16, 24 and 32 px without a word on which is which today (the frontend reviewer also got the numbers). Seven chose 24 px: designer, frontend and usability reviewer, a player on the phone, one on the desktop, a league admin, and a first-time visitor with deuteranomaly. A player with low vision chose 16 px, as an empty strip fills an enlarged view. All gave it 1 of 5 in weight, the usability reviewer up to 2 on phones. |
| Not taken | 20 and 28 px as in the cards (the frontend reviewer): nearly the same, but two values. Less room above than below, since the link's touch target adds some 10 px to the eye (the designer, the player on the phone). The first link and the time zone on one line (the player on the desktop, the admin). |
| Then | In every theme, and measured to the letters: see "The footer: even room in every theme". |
| Checks | `tests/e2e/daylight_pages.spec.ts` and `design/_tools/test_sections.mjs` ("the footer has 24 px"); an iPhone 17 (iOS 27.3, Simulator) |

## Maps: the empty list stands under its title (2026-12-28)

| Point | Decision |
|---|---|
| What | "No maps yet." stands 16 px under the title on `maps-none`, as in the app and as every list or form under a title without a sentence. Before: 32 px. |
| Checks | `design/_tools/test_sections.mjs` ("the sentence of an empty list") |

## Match list: a date in two parts (2026-12-28)

| Point | Decision |
|---|---|
| Found | Where the matches of a team or a player show their five columns (from 43rem of room, a window of about 722 px), ordinary values made them wider than their box: a year on the date needs 701 px, a year and "UTC+5:30" 741 px, a year and "UTC+13:45" 751 px, a callsign at its limit 51 px more. The list scrolled sideways at windows of 722 to about 860 px, the widths of upright tablets, and cut the sentence above it as well. With a year the Entered column broke its date inside, over three lines ("Wed 23 Dec / 2026, / 19:42 UTC+1"), at 722 to 866 px. From 1 January every match of a list carries a year. The other themes were worse: 4 to 21 px of scroll at 744 and 768 px with a year alone. |
| Now | While the table has 43rem to 51rem of room, both dates stand on two lines: the date, and under it the clock with its zone. From 51rem the played date has its line again. Nothing is hidden. Ten matches are 1118 px tall at 768 px (with a year before: 1430 px). |
| How | A date with a clock is written as two parts, by the server (`DateTimeFormatter::parts()`, `time_tag`) and by the script (`localParts()`, `when_controller.js`), with one space between. Neither part breaks inside. In that band the list draws a line break between them. No width is measured, so it holds in every font and theme. A date looks, reads aloud, and copies as before; where room is short it now breaks between its parts only. A script that writes a date itself uses the same helper (`writtenParts()`), as the end of a ban does on the ban page. |
| Rule | "The line ends after the date" became "a date with a clock is two parts; neither breaks inside; a line breaks only between them" (`docs/design/daylight.md`, "Dates day first" and "Wide tables"). The order of the parts and the comma are decided in one place per side. No template, style sheet, or layout test knows which part comes first. |
| From right to left | Each part takes its direction from its own first letter (`unicode-bidi: plaintext`), so an English part reads as written inside a text that runs from right to left. With `isolate`, first built, it stood there as "UTC+2 20:00" (seen in three browser engines). No page runs from right to left today. |
| "by" | It keeps the line of the callsign it leads to. A narrow Entered column left it alone above the name. |
| Left | With all of the longest values together (a year, "UTC+13:45", a match number of five digits, a callsign at its limit) up to 14 px are left to scroll at windows of 722 to about 736 px; the smallest upright tablet has 744 px. The columns stay at 43rem (the user). A callsign of 20 letters in one word still ends with one letter on a line of its own. |
| Not taken | Leaving it: from January it breaks the date rule for every viewer. The row of phones up to 51rem: it hides sorting by date played, the clock of the entry, the link on who entered, and three headings, and Entered still took three lines just above 51rem. A fixed width for the date columns (9.25rem), chosen first: it fits Daylight's font by 3 px and gives three lines in other themes ("Wed 30 May 2030," is 129 px in Daylight's font, 143 px in Verdana). A minimum width: one-line and two-line dates side by side. No-break spaces inside the date with columns shrunk to their content: a short date of the new year stayed on one line beside last year's once a long callsign widened the column. |
| Other languages | Asked by the user before the build. Browsers put the date before the clock in 116 of 118 languages measured and the clock first in two (Vietnamese, Ewe); the zone stands before the clock in five; what stands between date and clock differs widely. Date and clock never interleave, so two parts hold everywhere. The app has one language, and dates are not translated now. |
| Decided by | The user on 2026-12-28, in steps. The two-line date over leaving it or the row of phones: from a gallery at 375 to 1280 px; three reviewers (design, maintainer, frontend) were for it, five of seven players in roles for the row of phones. The columns stay at 43rem. Two parts over the fixed width: after a frontend review refused the width and three reviewers and seven players discussed it in two rounds (10 of 10). The rules for other languages: after four experts answered the user's question. All of them played by an AI. |
| Replaces | "Where room is short, the line ends after the date" of "Times in the reader's zone (2026-12-26)": the line now breaks between the two parts, whichever comes first. |
| Above 51rem | The Entered date may still take two lines where the table is tight, now broken between its parts and no longer inside the date. |
| Here | `reader_times()` writes a date with a clock in the same two parts, and the matches on every page of a team or a player draw the break at windows of 768 to 881 px (the window stands for the room of the table). "by" keeps the line of its callsign here too. On `player-many-matches` the list scrolled by 11 px at 768 px before. |
| Checks | `tests/Service/DateTimeFormatterTest.php` and `tests/Twig/Extension/DateTimeExtensionTest.php` (the parts, their order, the markup); `tests/e2e/local_time.spec.ts` ("A date with a clock", and that server and script write the same parts); `tests/e2e/ban_end.spec.ts` ("the end is a date in two parts"); `tests/e2e/daylight_pages.spec.ts` ("on a tablet held upright both dates of the match list stand on two lines", also with the parts swapped and from right to left, where each part must read as written; "the matches of a player or a team fit their box at every width" with the longest date and zone). Here: `design/_tools/test_pages.py` (`ReaderTimesTest`), `design/_tools/test_teams.mjs` ("on an upright tablet"), `design/_tools/test_cards.mjs` ("a date stays on one line"). Seen in all twelve themes in Chromium and in three of them in Firefox and WebKit, with a year and "UTC+5:30"; Safari on iOS 27.3 in the Simulator (iPad mini upright, 756 px wide), before and after, and an iPhone 17 after. |

## Match list: two lines up to 58rem (2026-12-28)

| Point | Decision |
|---|---|
| Found | In a review of "Match list: a date in two parts". Just above 51rem of room, where the played date took one line again, the list could still be wider than its box. The limit had been worked out in Daylight's font: with all of the longest values the list scrolled by 14 px at a window of 882 px there. In the themes with Verdana a year and "UTC+1" were enough (821 px in 816 px of room). |
| Now | Both dates stand on two lines until the table has 58rem of room, a window of about 994 px. From there the played date has its line. A window of 1024 px, a tablet held sideways, looks as before. |
| Why 58rem | With a date on one line and all of the longest values the columns need 831 px in Daylight and 905 px in Verdana, the widest font of the themes; 58rem is 928 px. Measured in all twelve themes with Verdana and Helvetica Neue from a Mac, on the pages of a player and of a team. The themes with the system font were drawn in Verdana too, which is wider than the system font of iOS. |
| Price | Between windows of 882 and 994 px the played date stands on two lines where it had one. |
| Then | In the other themes the list still scrolled between 43rem and 58rem: see "Match list: closer columns on tablets in the other themes". |
| Replaces | 51rem, and "windows of 768 to 881 px" for the pages here (now 722 to 993 px). |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("above a tablet's width the match list holds the longest values"; no test browser has Verdana, so its letters stand wider in `skyblue`), `design/_tools/test_teams.mjs` ("on an upright tablet"). With the real Verdana above the band: all twelve themes in Chromium, three in Firefox and WebKit. Safari on iOS 27.3 in the Simulator in `skyblue`, with a year and "UTC+5:30": a page 890 px wide before and after, and an iPad Pro 13-inch upright (1032 px) with the date on one line. |

## Match list: closer columns on tablets in the other themes (2026-12-28)

| Point | Decision |
|---|---|
| Found | The five columns start at 43rem of room, worked out in Daylight, whose cells have 8 px at the sides. The other eleven themes have 16 px, 80 px more for five columns, and five of them use Verdana, the widest font. There the list of a player scrolled sideways with a year on the date by 2 px at a window of 744 px and 10 px at 768 px, with a callsign at its limit by 33 px at 768 px. |
| Now | From 43rem to 58rem of room the cells of this list have 8 px at the sides in every theme, and the line above them starts where they do. Daylight, phones, and wide screens stay as they were. With the real Verdana nothing scrolls any more, except all of the longest values at 722 px (8 px). |
| Not taken | Leaving it. The columns from 45rem or 48rem: it changes Daylight for the padding of the others and hides sorting by date played, the clock of the entry, and the link on who entered on tablets; from 45rem it still scrolled. |
| Price | On tablets the columns of the other themes stand closer. At 58rem the padding and the one line of the date come back together, so "Match" gets narrower there. |
| Fault | Found by the reviewers in the pictures, there since "a date in two parts": in Chrome an empty line stood between date and clock under "Entered" in the other themes, at nearly every width of the range. The space after the date wrapped by itself where the column was as wide as the date, and the drawn break added a line. The date no longer wraps by itself. The check had asked only that the clock stands below the date; now it must stand right below. |
| Decided by | The user on 2026-12-28, from a gallery of the ways at 375 to 1280 px; three reviewers (design, maintainer, frontend), played by an AI, put this way first. |
| Replaces | "Open" of "Match list: two lines up to 58rem". |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("the clock stands right below its date", "the match list fits with letters as wide as Verdana"), `design/_tools/test_teams.mjs` ("on an upright tablet"). With the real Verdana and Helvetica Neue: all twelve themes in Chromium, four in Firefox and WebKit. Safari on iOS 27.3 in the Simulator (iPad mini upright, `skyblue`), before and after. |

## Long names outside tables (2026-12-29)

| Point | Decision |
|---|---|
| Found | In the app on 2026-12-27, by writing a team name of 50 letters in one word and a callsign of 31 into 73 pages: at seven places the name left its box or made the page or its table scroll sideways. They were the heading over the other matches of a match's teams, the note about a late entry, the team name over a match's players, a card under "Online now", the link under "Your team", the caption of a team's matches, and who entered a match. |
| Now | A name stays whole while it fits its line and breaks where it does not. How many lines it takes is free; no dots, no added sign, and a linked name keeps its underline. Written as a rule in `docs/design/daylight.md`, "Width". |
| Here | The pages had the same faults and more: some thirty kinds of places, with page titles, notices, messages, the lists of a confirmation, and the choices of a picker among them. Two causes: a paragraph or heading did not break a word longer than its line, as it does in the app, and a stack (grid or flex) never got narrower than its longest word. `base.css` has the rules at its end, under "Long names". |
| Ordinary names | Three changes. The cards under "Only on this website" write name and team as one text, as the app does. In a match's line-up, the list of invitations and "by" under "Entered", a callsign has its seams, so it breaks as "candido. / herzog" and inside a piece only where that alone is too long. With four-digit ratings the line-up no longer reaches 9 px past its box at 320 px. |
| Price | In the list of invitations at 768 px "candido.herzog" takes two lines where it had one: a cell that lets a long name break gives up room to the others. |
| With a hyphen | A hyphenated name is kept on one line, so a long one had to be freed in every place of its own: titles, sentences, results, lists of matches. Found in the review; the first check had replaced such names by one without a hyphen. |
| In Safari | Beside a callsign of two lines, the rating of a line-up stood 12 px outside its column. Only Safari's engine does so; the rating keeps its width now. |
| Exceptions | Three names are still cut with "…", because their place has one line only: the callsign in the header from 80em (written down under "Mobile"), the team in the account menu, a chosen entry of a picker. The full name stands on the page of the player or the team. The user on 2026-12-29. The one line of a message in the inbox is cut too, but it is a text, not a name. |
| In the app | Since 2026-12-29 a callsign has its seams there too in a match's line-up, in the list of invitations, and where the matches of a team or a player say who entered one, on phones as well (`tests/Application/CallsignSeamsPageTest.php`). |
| Also written down | The two decisions of 2026-12-28 on the server list, under "Wide tables" of the rules. |
| Decided by | The seven places in the app: the user on 2026-12-27. The rule: the user on 2026-12-29. The rest was left to a review: three reviewers (design, frontend, maintainer), played by an AI, once at the end. |
| Checks | `design/_tools/test_long_names.mjs`: each name, with a hyphen and without, in one place at a time, on every page that shows it, at 320, 768 and 1280 px; the rating in Safari's engine. Safari on iOS 27.3 in the Simulator (iPhone 17), five pages before and after. In the app `tests/e2e/long_names.spec.ts`. |

## The footer: even room in every theme (2026-12-31)

| Point | Decision |
|---|---|
| Found | With 24 px in Daylight and 16 px in the eleven other themes, the letters of the first link stood 34 px (Daylight) and 28 to 29 px (the others) below the footer's edge: its touch target is 44 px tall, its letters are about 19 px. The footer looked emptier above than below. |
| What | 24 px in every theme, measured to the letters above and to the theme select below. The footer is 2 px taller than with 16 px in the other themes; in Daylight it is about 11 px shorter than before. The touch target stays 44 px. |
| How | The list of links moves up by half of what the target is taller than the letters: `min(0px, (1.2em - 44px) / 2)`. It follows the size of the letters, so no font is measured, and letters twice as large do not move to the edge. |
| Decided by | The user on 2026-12-31, from a picture of two ways, after preferring 16 px before. Eight roles played by an AI discussed it in two rounds: designer, frontend and usability reviewer, a player on the phone, one on the desktop with protanomaly, a first-time visitor with deuteranomaly (both with pictures simulated for their eyes), a league admin, a player with low vision. First 16 or 24 px: all for 24 px on the desktop, split on the phone. Then four ways: all eight for this one, at every width and in every theme. They knew of the user's 16 px and said they set it aside. |
| Not taken | 16 px as it was: the select stands close to the edge of the window. 16 px even to the eye: "FAQ" stands close under a faint line, worst in Skyblue. 24 px as it was in Daylight: 10 px more above than below. 16 px on phones and 24 px on the desktop: one rule is simpler, and the difference is 2 to 5 px. |
| Replaces | "Not taken: less room above than below" of "The room in the footer (2026-12-28)". |
| Then | Three roles hardly saw the line above the footer in Skyblue and Dark: see "The lines of the other themes". |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("the footer has 24 px", all twelve themes, with and without links; "letters twice as large") and `design/_tools/test_sections.mjs` ("the footer has 24 px"). Measured in Firefox and WebKit in all twelve themes at 320, 402, 768 and 1200 px. Safari on iOS 27.3 in the Simulator (iPhone 17): Skyblue before and after, Daylight after. |

## The lines of the other themes: a share of the ink (2026-12-31)

| Point | Decision |
|---|---|
| Found | The line under the header and above the footer had a colour picked by hand per theme. Painted, it had a contrast to the page of 1.0 in Eggshell, 1.2 in Skyblue, 1.2 to 1.5 in Cream, Simple orange, Fabulous, Snow, White and Blossom, and 1.6 in Dark. In one theme it showed, in the next it did not. |
| What | In these nine themes 25 % of the text's colour on the page, as the frame of a country flag: 1.5 to 2.1 everywhere. One default (`--nav-border-color` in `assets/styles/base/_variables.scss`), so a new theme gets a fitting line by itself. |
| Unchanged | 6x7 keeps its light line (13), 42 has none, Daylight sets head and foot apart by their own surfaces. |
| Price | The line loses its tint, seen most in Fabulous and Blossom. |
| Decided by | The user on 2026-12-31, from a picture of all nine themes. Before, eight roles played by an AI, each asked alone with four ways under neutral letters: designer, frontend and accessibility reviewer, a player on the phone, one on the desktop with protanomaly, a first-time visitor with deuteranomaly (both with simulated pictures), a league admin, and a player with low vision. Seven chose 25 %, the player with low vision 40 %. All gave it 2 of 5 in weight. |
| Not taken | As it was: it looks like a mistake. 40 %: the least important line becomes the strongest. No line: the gap separates the footer, but under the header the bar runs into the title. |
| Then | The frame of the theme select was as faint: see "The fields of the other themes". |
| Checks | `tests/e2e/theme_contrast.spec.ts` ("the lines under the header and above the footer are visible"), in Chromium and Firefox. WebKit has the same colours. Safari on iOS 27.3 in the Simulator (iPhone 17): Eggshell before and after. |

## The fields of the other themes: a clear frame, a line around the one in use (2026-12-31)

| Point | Decision |
|---|---|
| Found | In nine themes a field's frame had a contrast of 1.3 to 2.5 to the field; [WCAG 1.4.11](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html) is commonly read as asking 3. The field in use showed by the colour of a thin line and a glow of 1.1 to 1.5. In Simple orange, Cream and Blossom that colour was close to the red of an error: 19, 45 and 24 apart (CIE Lab), with deuteranomaly 7, 16 and 22. |
| Frame | 55 % of the text's colour, one default (`--input-border-color` in `assets/styles/base/_variables.scss`): 3.2 to 4.5. Daylight, Simple orange and Blossom keep their own, which had 3.3 to 5.3. The tag "Deactivated" and the note on a picture that saving removes use the same colour. |
| In use | A line of 2 px with a gap of 2 px. Daylight keeps its own of 3 px. A field with an error stays red inside it. |
| Its colour | As it was, but the text's colour in Simple orange, Cream and Blossom: 90, 76 and 46 from the error's red, at least 25 with a deficiency. |
| Arrow | Lighter in Dark: 5.4 instead of 2.85. |
| Decided by | The user on 2026-12-31, from pictures. Before, the eight roles played by an AI named in "The lines of the other themes" judged in three rounds. All chose the line with a gap; the frame was 5 for 55 % and 3 for 70 %. |
| Not taken | One thick frame without a gap, also with a soft shadow: seven had proposed the frame themselves, but beside an error it differs by colour alone, and on a field with an error the two run together. A light fill: with a clear frame it hardly looks locked, but an empty field might, and it adds nothing. A shadow inside: not to be seen in Dark. |
| Against it | Five of the eight wanted blue for the three themes, since it is farthest from red. The user took the text's colour: it fits every theme. A second reason given to the user, that buttons are dark in use already, was wrong: in nine themes they had no line at all. Blossom is the closest case. |
| Then | The line got one colour per theme for fields, links and buttons alike: see "The line around what the keyboard has reached". |
| Checks | `tests/e2e/theme_contrast.spec.ts` ("a field shows its frame and its arrow", "the field in use has a line around it that is not like an error", "a field with an error keeps its red while in use"), in Chromium and Firefox. WebKit measured by hand in all twelve themes. Safari on iOS 27.3 in the Simulator (iPhone 17): Cream before and after. |

## The example in an empty field: 70 % of the text's colour (2026-12-31)

| Point | Decision |
|---|---|
| Found | "think of a good name" in the empty name of a team had a contrast of 2.5 to 3.2 to the field in nine themes; [WCAG 1.4.3](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html) asks 4.5 for text. In Cream and Eggshell its blue-grey was foreign to the theme. On the pages looked through, it is the only text field with an example. |
| Colour | 70 % of the text's colour, one default (`--input-placeholder-color` in `assets/styles/base/_variables.scss`): 4.8 to 6.5. Simple orange, Blossom and Daylight keep their own, which have 4.8 to 6.8. |
| Decided by | The user on 2026-12-31, from pictures. Before, four roles played by an AI (design, accessibility, a player with protanomaly, one with deuteranomaly) judged apart from each other: all put 70 % first. |
| Not taken | Just enough in each theme, about 4.6: nearly the same to the eye, but a value for every theme. Italics: harder to read. |
| Against it | In Dark the example is closest to a typed name, 6.3 to 11.2. All four named it and held a mix-up unlikely. |
| Checks | `tests/e2e/theme_contrast.spec.ts` ("the example in an empty field can be read and does not look typed"), in Chromium and Firefox. WebKit measured by hand in all twelve themes. Safari on iOS 27.3 in the Simulator (iPhone 17): Dark before and after. |

## The line around what the keyboard has reached: one colour per theme (2026-12-31)

| Point | Decision |
|---|---|
| Found | In nine themes, all but Daylight, Fabulous and Blossom, a button reached by keyboard had no line: its rule named a colour that only Daylight sets, so the browser dropped the line. Links had the same blue in those themes, with 2.1 to the page of Skyblue; the theme select in the footer had 2.4 there and 2.5 in 42. Three names stood for one thing, and the rule was copied into seven components. |
| What | One rule (`assets/styles/base/_focus.scss`) and one colour per theme (`--focus-color`) for links, buttons and fields: a line of 2 px with a gap of 2 px. |
| Colours | The theme's own where it is far from the red of an error: Dark `#38bdf8`, Skyblue `#0369a1`, Snow and White `#0284c7`, Eggshell `#5f6f52`, 6x7 `#4a9eff` on the page and `#0284c7` on a card. The text's colour in 42, Cream and Simple orange. At least 3 to the ground everywhere measured. |
| Unchanged | The colours and the width in Daylight, Fabulous and Blossom. Their menu button and foldable lines had the browser's line in Fabulous and Blossom and have the theme's now. |
| Inside the box | In the list of messages and at "What do the rank images mean?" the line lies inside: the box cut off 3 px of it. Daylight keeps its gap of 2 px outside ("Focus" in `docs/design/daylight.md`); there the box no longer cuts, and an unread message at the end of the list rounds its own corners. |
| Decided by | The user on 2026-12-31, from pictures: the theme's colour. |
| Against it | Three of four roles played by an AI (design, accessibility, a player with protanomaly) preferred the text's colour in all nine, mostly by a little: one rule, at least 8.4, and it stands apart from a filled button like "Save", where the theme's colour looks like part of the button. The player with deuteranomaly preferred the theme's colour. All four found it the more natural one within a theme. |
| Renamed | `--color-outline` is gone; `--focus-color` says the same. `--focus-on-surface-color` is new, for a light card on a dark page. |
| Checks | `tests/e2e/theme_contrast.spec.ts` ("whatever the keyboard reaches has the line of the theme around it"): seven pages, wide and narrow, twelve themes. By hand: all 44 kinds of pages found from the menu, as admin and as player, in 42, 6x7, Skyblue and Daylight. In Chromium and Firefox; WebKit measured by hand in all twelve themes. Safari on iOS 27.3 in the Simulator (iPhone 17): the theme select in 42 before and after. |

## What the browser draws itself in Dark (2026-12-31)

| Point | Decision |
|---|---|
| Found | On the iPhone the arrow of the theme select was nearly black on the dark field, and it stood in the middle of the select instead of at its end (seen in Dark and 42). In Chrome the calendar symbol of a match's date had 1.5 to the field. No theme told the browser that its page is dark. |
| Arrow | The theme select draws the arrow of the form fields in every theme, as Daylight did already. |
| Symbols | Dark sets `color-scheme: dark`. It also covers what else the browser draws there, such as scroll bars. |
| Decided by | The user on 2026-12-31, from a picture of both ways and the two together. |
| Not taken | Only the arrow: the calendar symbol stays dark. Only the setting: the arrow stays in the middle. |
| Unchanged | 42 and 6x7: their pages are dark, but their fields are light, so the dark symbols show. |
| Checks | `tests/e2e/theme_contrast.spec.ts` ("a field shows its frame and its arrow", "the calendar symbol of a date shows"), in Chromium and Firefox; WebKit draws no calendar symbol. By hand: the colours of all elements on 44 kinds of pages in Dark, with and without the setting; no visible one changed on a whole page. Safari on iOS 27.3 in the Simulator (iPhone 17): Dark before and after. |

## Opponents: the record fits phones in every theme (2027-01-01)

| Point | Decision |
|---|---|
| Found | The record against each opponent was to fit phones (the user, 2026-12-28), but the rating change was cut off. In the other eleven themes the cells had 16 px at the sides instead of 8. In every theme "11 opponents" under the names kept to one line and its column wide, so with two digits for W, D, and L the table was up to 19 px wider than its frame at 360 px in Daylight too. |
| What | Where the table leaves out two columns, its cells have 8 px at the sides, and W, D, L, and Change 4 px at their start. The number of opponents may take two lines, as the names above it. With up to two digits the table fits from 344 px on, and every word of a name stays whole. |
| Why 4 px | With 8 px the longest word of a name broke inside at 360 px in Daylight ("Oberbrunn / er"). |
| Left | With two digits, at 320 px: up to 4 px to scroll in Daylight and 5 to 8 px in the themes with Verdana, and a word as long as "Oberbrunner" can break inside. Three digits still make phones scroll it. |
| Price | On phones the columns stand closer. Where the record is long, a name of two words or the number of opponents can take two lines. |
| Decided by | Not asked: the same way as the user chose on 2026-12-28 for the match list. |
| Checks | `tests/e2e/long_names.spec.ts` ("the record against each opponent fits phones in the themes with …"), `design/_tools/test_teams.mjs` ("beside a long record the longest word of a name stays whole"), both in Chromium. By hand with the real Verdana, on the teams with the longest records: all twelve themes in Chromium, four in Firefox and WebKit. |

## Match list: who entered a match stays in its column (2027-01-01)

| Point | Decision |
|---|---|
| Found | On tablets the line "by stanton.mccullough" under Entered took up to 21 px more than its cell has for text. In the themes with Verdana the list of a player scrolled sideways for it, by up to 13 px at windows of 722 to 1024 px; in Daylight the name ran into the 16 px between the table and the edge of its card. |
| Cause | A callsign with seams ("stanton." / "mccullough") asked the column only for its longest part, took the whole width of the column, and "by" before it came on top. |
| Now | It asks for its whole width up to the limit of 9rem, and the column grows with it. So only a callsign longer than that breaks, the others keep their line, as the limit was meant from the start (2026-12-27). Here too. |
| Price | "Match" gets up to 23 px narrower where such a name is in the list, so a match can take a line more. |
| Not taken | The callsign as plain text in the line: ordinary ones such as "demetris.botsford" took two lines on tablets. A row of two boxes: a copied "by name" broke into two lines. |
| Decided by | Not asked: the limit did not do what it was for. |
| Checks | `tests/e2e/long_names.spec.ts` ("who entered a match: a callsign with seams stays in its column on tablets"), `design/_tools/test_teams.mjs` ("who entered a match stays in its column"), both in Chromium. By hand with the real Verdana, on four pages at 722 to 1280 px, in three themes: Chromium, Firefox, and WebKit. Safari on iOS 27.3 in the Simulator (iPad mini upright): Daylight before and after. |

## A date without a clock is one part (2027-01-01)

| Point | Decision |
|---|---|
| Found | Since the turn of the year nearly every date of a list carries its year. In the list of teams "28 Dec / 2026" stood on two lines, in nearly every row: at 640 to 768 px for everyone, and on phones of 390 to 430 px for a viewer whose zone is UTC, whose dates are no buttons. |
| What | A date without a clock does not break inside, in the app and here. |
| Opponents | In "Record against each opponent" the last match ("28 Dec 2026 won 4:2") broke before the score at windows of 640 to 834 px. It keeps one line; a long name of an opponent breaks sooner. For that room the cells have 8 px at the sides up to 50rem in every theme (Daylight has them everywhere), and the columns Matches and Last show from 39rem on (before: 36rem), here too. |
| Price | Windows of about 605 to 655 px no longer show Matches and Last. |
| Decided by | Not asked: the rule "neither part breaks inside" (2026-12-28), applied to dates of one part. |
| Checks | `tests/e2e/local_time.spec.ts` ("A date without a clock"), `tests/e2e/long_names.spec.ts` ("the last match stays on one line on tablets"), in Chromium. By hand with the real Verdana: every date on about 50 pages at five widths from 320 to 820 px, in Daylight and Skyblue; the opponents of three teams at 600 to 900 px in eight themes, with the longest values. |

## Found beside the app on tablets (2027-01-01)

| Point | Decision |
|---|---|
| Found | Five checks (played by an AI) put the pages of the app beside these at phone, tablet, and desktop widths; two more repeated each measurement. |
| A match's headline | For those who may edit, "Pagac, Kuhlman and Swift beat Steuber-Schuster 4–2" stood on 5 lines beside "Edit" and "Delete", in the app at 600 to 800 px, here at 768 to 831 px. The buttons stand below it now until about 832 px, here and in every theme: 2 lines in Daylight. |
| Keyboard | Below 1024 px the tab bar covered what the keyboard had reached: 8 of 50 stops in the list of teams on a phone. The browser now scrolls it clear of the bar, here too. |
| Players, Activity | 48 px between the number and the next column, as agreed on 2026-10-26 (the app had 16 px, so "9.47 just now" read as one value). 24 px at windows of about 960 to 1100 px, where seven columns leave the callsigns little room. Daylight only; the other themes have 32 px. |
| Decided by | Not asked: faults, or agreed before. |
| Checks | `tests/e2e/daylight_pages.spec.ts` ("is not squeezed beside its buttons", "the keyboard reaches nothing behind the tab bar", "the number of a player's activity"), `design/_tools/test_match.mjs` (the first two), in Chromium. |

## Small faults beside the app (2027-01-01)

| Point | Decision |
|---|---|
| Found | The same five checks (played by an AI) as above. |
| Tables in written texts | The cells touched ("Corwin Ltd9") and headings stood centred over their column, here too. Now 16 px between the columns, the first in line with the text, headings at the start of their column unless the text aligns them (`---:` in Markdown, `align` in HTML), a thin line under each row but the last. Tables without a row of headings get no lines: old texts use them to place things. Every theme. |
| Preview of a page | In Daylight its white box stopped at 65 characters, with the grey frame empty beside it at windows of about 900 to 1020 px. It fills the frame as here; the lines in it keep their measure. |
| Words | The news form says "Text" and "Author", not "Raw content" and "Author override". Without a picture, a team or player is offered "Add a picture" and no removal. Who bans a player without a team reads "They can still log in." |
| As here now | "Never" in the roster and the sentence in a box ("Bans", "Admin comments") in the quiet ink, 12 px below that sentence, a line of 2 px above the sum of the record against each opponent, 6 rows for admin comments, and a darker line around a field under the mouse. |
| Printing | The tab bar is not printed: it covered rows at the foot of a sheet, here too. |
| Decided by | Not asked: faults, or as here before. The user may still choose other words for the news form. |
| Checks | `tests/e2e/static_page_edit.spec.ts` ("the columns of a table in a text stand apart", "a table keeps the alignment its writer chose", "the white box of the preview fills its frame"), `tests/e2e/daylight_pages.spec.ts` (four tests at its end), `tests/Application/` (`NewsAddPageTest`, `UserBanPageTest`, `TeamEditPageTest`, `UserProfileEditPageTest`, `SectionSurfacesPageTest`), `design/_tools/test_league_pages.mjs` ("the columns of a table in a text"), all in Chromium. |

## Rare states beside the app (2027-01-01)

| Point | Decision |
|---|---|
| Found | Five checks (played by an AI) put refused forms, failed loads, notices, extreme windows, and the computed styles of the app beside these pages; two more repeated each measurement. 24 differences were real and worth a change. |
| Who checks a form | The website, not the browser, on every form, as the pages here have it (`novalidate`). Six forms of the app showed the browser's bubble, one field at a time and in its own words. New messages: "Enter the date and time.", "Use 0 or more.", "Use a smaller number.", "Enter a name.", "Enter the owner.", "Enter the host.", "Use a number from 1 to 65535.", "Enter a title.", "Write the text.", "Choose a captain.", "Choose a JPEG, PNG or WEBP picture.", "Use a whole number, such as 4.", "That is too far ahead. Choose “No end” instead.", "Shorten the text …" for what is too long to store, and two for a server another one has. |
| An emptied date | The match form ended on an error page, and everything typed was lost. Now refused at the field. |
| On the screen | The summary of a refused form, and the line "No answer from the website.", scroll into view. On the ban page on a phone nothing of the summary could be seen. Turbo's progress bar stays hidden after the 30 seconds too. |
| Names | The title trail shows a callsign as it is; on five pages it read `hyatt.<wbr>jamison`. |
| Long addresses | In written texts they break, here too: news and the preview of a team made a phone's page scroll sideways. Words in a table stay whole. |
| Spinner in a heading | 0.8em and nearer to the arrow, here too: beside "No." it ran 3 px into the next heading. |
| As here now | The room in empty boxes, above and below the summary in a white box, and between "Nobody is online right now." and the first server; the white box of a failed preview; "Last match: none yet" in grey; no line above a player's matches without one; darker links in the trail and the footer under the mouse, a white "Log in"; the mono font for "Rating after" and "Activity"; 8 px at the sides of the ledger's cells; the arrow of a rating change with forced colours; a long name in "Past seasons". |
| Price | Enter in an empty field of a form that is not complete now sends it, and the page comes back with its summary; before, the browser stopped it. |
| Late entry | 32 px under its note in the app; here too since 2027-01-01 (24 px before). |
| Decided by | Not asked: faults, or as here before. |
| Checks | `tests/Application/FormsSayWhatIsMissingTest.php`, `tests/Application/PlayerTrailTest.php`, `tests/e2e/rare_states.spec.ts`, `tests/e2e/form_refused.spec.ts` ("A summary far down the page"), `tests/e2e/busy_button.spec.ts` ("the alert is on the screen", "progress bar stays hidden"), in Chromium; the last one in Firefox and WebKit too. |

## Every page beside the app (2027-01-01)

| Point | Decision |
|---|---|
| Found | Seven checks (played by an AI) put each of the 151 pages here beside the app once more, this time also with bans, servers, a running season, and written rules, which the demo data lacks; with two admins saving one page; at tablet widths; in Firefox and WebKit; and by what a screen reader gets. Two more repeated each measurement. 137 pages were the same, 8 differ as decided, 6 had a fault. |
| A silent game server | The app said "no answer for 29980212 min". Now rounded as agreed on 2026-10-30 ("5 h", "3 days"); one that never answered, such as a new one, reads "no answer yet" (a new one counted as answering for 10 minutes). While no server answers, the line below leaves "Updated … ago" out: each server says its own age. |
| A notice that fails | The app showed Turbo's "Content missing" on the team page and the match list. The place stays empty now: most viewers have no notice to miss. |
| Screen readers | After a page link in the matches of a team or a player the focus was lost and nothing was said. It goes to the list's caption now, which brings the first new rows into view, and a line says "Matches 11 to 20 of 110", as the rating list does. Page links of the player list load the page, as before. "No player matches …" is said, the groups in the fields have names, and the entry of the menu a page belongs to carries `aria-current="true"` (here "page"). |
| A search without an answer | The player and team fields said "No player matches …" for names that exist. Now: "Could not load the names. Type again to retry." |
| A match saved unchanged | It lost the seconds the game server had reported and named the referee as its last editor. The same minute is no change now. |
| The link could not be sent | The e-mail page says which address it means. |
| Warnings under buttons | A new press takes away the warning under another button, and inviting a player says that the note is kept. |
| As here now | Callsigns on "Bans" and in invitations break at their seams; server names are bold; the standings' columns are 6.5rem each from 1024 px on (they began at 1026 px); "Log in" and the links to other seasons answer the mouse at every width; only the numbers of "Rating after" use the mono font; "Never" and "A match can have at most 6 teams." in the quiet ink. |
| Small things | The line around the account button is 2 px off, as the rule "Focus" says; initials in the player fields are as large and as blue as in the lists, the names there a little bolder; the title "Invitation" is as bold as any notice title. |
| Changed here, as the app | No dotted line under an age on its own ("no answer for 18 min", "Not updated for 8 min"); "3 min ago" on the page for two admins has one, as a tap shows the time. "Updated 1 min ago" stands as near to the last group as the groups to each other. |
| Room above the footer | 64 px below "Older versions" too, in the app and here. |
| Left alone | "e-mail" may break after its hyphen in running text, as here. 24 px more above "Ban player" until a length is chosen. The suggestions for a new captain have no heading: every row says "no team". |
| Decided by | Not asked: faults, or agreed before. |
| Checks | `tests/e2e/rare_states.spec.ts`, `tests/e2e/team_sort.spec.ts` ("its page is announced", "names the rows that came"), `tests/e2e/messages.spec.ts` ("have names for a screen reader"), `tests/e2e/busy_button.spec.ts` ("A new press"), in Chromium, `team_sort` and `busy_button` in WebKit too; `tests/Application/` (`OnlineNowServersTest`, `MenuSectionTest`, `BanListPageTest`, `TeamInvitationsFragmentTest`, `UserBanPageTest`, `UserListPageTest`, `ServerListPageTest`, `MatchFormPageTest`, `EmailNotificationsPageTest`). What a screen reader says was read from the page, not heard. |

## The title is said after a link (2027-01-01)

| Point | Decision |
|---|---|
| What | After a link inside the website a screen reader heard nothing: Turbo only swaps the body of the page. A hidden line says the page's title now ("Teams · BZOWL"), once, also after Back and after a form that leads on. |
| Not said | When the page puts the focus on its own message (a refused form, search results), and when a list is sorted or paged in place: both are heard already. |
| Here | The pages here load whole, so the browser reads their titles itself. Nothing to change. |
| Decided by | The user, 2027-01-01. |
| Checks | `tests/e2e/page_title_said.spec.ts` in Chromium, Firefox and WebKit. It reads the line, not a screen reader. |

## A search without an answer (2027-01-01)

| Point | Decision |
|---|---|
| What | The searches of the player list and the match list said "It may still have worked, so check before you try again", as every form does. A search stores nothing, so there is nothing to check. They say "No answer from the website. Try again." now. |
| Not said | "Everything you entered is still here.": the line stands beside the fields, and trying again is a press. |
| Unchanged | Every form that stores something keeps its warning. |
| Here | No page shows a search without an answer. Nothing to change. |
| Decided by | The user, 2027-01-01. |
| Checks | `tests/e2e/busy_button.spec.ts` ("only asks to try again") in Chromium, Firefox and WebKit; `tests/Twig/SubmitButtonTemplateTest.php` (both searches, and no other form). |

## Matches on a phone: the date under the match (2027-01-01)

| Point | Decision |
|---|---|
| What | In the matches of a team or player, windows below 722 px show "No." and "Match"; the date played stands in a line of its own under the result, above the rating change and the entry, as in the app. |
| Why | The column "Played" made the list 10 px wider than a window of 390 px, so it scrolled sideways, and left the results little room. |
| Price | A phone has no heading to sort by date played, and no spinner while that order loads; the line above the table still names the order. |
| Decided by | The user, 2027-01-01, from pictures. |
| Checks | `design/_tools/test_as_the_app.mjs` ("the matches of"), `design/_tools/test_sections.mjs` ("has one line, under the match") |

## Small sizes: as in the app (2027-01-01)

| Point | Decision |
|---|---|
| What | Small sizes that differed by a few pixels follow the app, which does not change. |
| Headings | Lines 1.25 apart (before: 1.15). A page's title and the titles on the pages of news and bans keep 1.15, but a player's name, the title of a card, has 1.25. News titles on the home page and headings in a news text have 1.3. "Earlier in this conversation" is 20 px (before: 22.4). |
| Tags | 23.6 px high, with a frame 25.6 (before: 2 px more). The state of a ban stays lower, 19.3 and 21.3 px. "You" is 20.2 px high, beside a player's name as a title and under "Online now" 19.5 (before: 23). The unread count beside "Inbox" is 22 px high. |
| Buttons | Line height 1, and 1.2 where the words may wrap (before: 1.2 on all); still 44 px high. Small ones have text of 15 px (before: 15.2). |
| Text | The lines under a match on a phone are 15 px (before: 14), the title "Preview" and a heading in a news text are 18 px at every width (before: 16.8, and 17 on a phone on the news page), "BZOWL" in the header is 20 px and 8 px after the owl (before: 20.8 and 9.6). A match on two lines in "Every match with its rating" has lines 1.3 apart (before: 1.6). |
| Room | 16 px above and below the text of a message in the list (before: 14.4), 8 px before the arrow of a folded search and between picture and name in the header (before: 6.4), 12 px between the parts of "Replying to" and 8 px above and below them (before: 9.6). |
| Links | The line stands 2 px under the letters (before: 0.2em, 3 to 5 px), under a sortable heading too. The breadcrumb, the time, quiet buttons, and the way to another season keep 0.2em, the teams in a result 0.15em. |
| Price | The line of a link nearly touches an underscore in a callsign, as in the app. At 320 px a list of ten matches is about 50 px longer. |
| Not included | What one sees at once: the arrow of a select, the Login button, and the room between a title and its buttons on phones (all three decided the same day, see below); the typeface of score and number in the match list. |
| Decided by | The user, 2027-01-01, from a table of examples. |
| Checks | `design/_tools/test_as_the_app.mjs` (from "the lines of" on) |

## The arrow of a select: as in the app (2027-01-01)

| Point | Decision |
|---|---|
| What | The arrow is the app's: drawn about 13 px wide beside text of 18 px (before: 11), in a box one and a half times as large as the text. The box stands 12 px from the edge and keeps 64 px free (before: 40), so a field as wide as its choices, such as "Duration", is 24 px wider. |
| Little room | In the searches for matches and players and in "Rows" of a team's rating the box stands 8 px from the edge and keeps 36 px free. |
| Theme | The choice of a theme is 46.8 px high, 45.2 px on a phone (before: 44), and its text starts 12 px from the edge (before: 12.8). |
| Why | The arrow is easier to see and as strong as the text beside it. The app does not change. |
| Considered | The app takes the smaller arrow from here: narrower fields. |
| Decided by | The user, 2027-01-01, from a picture of both. |
| Checks | `design/_tools/test_as_the_app.mjs` ("the arrow of", "the choice of a theme"); what is drawn is measured in the picture |

## A guest's Login button: as in the app (2027-01-01)

| Point | Decision |
|---|---|
| What | From 1024 px on, beside the menu, its words are 16 px like the menu's and it has no edge: 101 px wide (before: 18 px and 109). Below that it has the room of every button at its sides: 111 px on a phone, 113 on a tablet (before: 106 and 109). The sign is 20 px, the height stays 44 px. |
| Why | On a desktop it matches the menu beside it. The app does not change. |
| Considered | The app takes the button from here, a little stronger on a desktop. |
| Decided by | The user, 2027-01-01, from a picture of both. |
| Checks | `design/_tools/test_as_the_app.mjs` ("a guest's Login button") |

## Buttons below a title: 16 px (2027-01-01)

| Point | Decision |
|---|---|
| What | On phones the buttons stand 16 px below the title, here and in the app, whatever the theme. The app had 12 px on the league's own pages, a match, a team and a news entry and 16 px on the lists; here it was 20, 16 and 8 px. |
| Stays | 12 px in the card of a player and under the welcome on the home page ("Edit welcome text", 2026-12-25). |
| Considered | As the app was, 12 or 16 px depending on the page. |
| Decided by | The user, 2027-01-01, from a picture of both. |
| Checks | `tests/e2e/title_buttons.spec.ts`; `design/_tools/test_as_the_app.mjs` ("the buttons under") |

## Both ways: what the app decided, here too (2027-01-01)

| Point | Decision |
|---|---|
| Why | An alignment goes both ways (the user): where a decision was made for the app, the pages here follow it. Each point below was decided before; nothing new is decided here. |
| Home | "Latest results" start with "Match #21", the date beside it; the place of "Your team" reads "rank 1 of 16"; "Won", "Lost" and "1st of 3" are bold in the list under the rating line, on the team page too. |
| Players | A visitor sees no servers; "Server Tracker" in capitals; "Joined" has the dotted line of a time. |
| Forms | The name of a map: the error right below the field, then the hint. A new captain: the hint counts the players without a team. How long a ban lasts: the focus frame goes around the button and its text. |
| Room | "Members" under Edit is 48rem wide, as the form above it. 32 px under the note of a late entry. The fold about the rank images is one line. The menu is 16 px from the logo between 1024 and 1279 px. A page's name on two lines in "Pages" stands close (1.3). |
| Matches of a team or player | Five columns from a window of 722 px instead of 768 px, as the app has from 43rem of room; both dates on two lines from there to 993 px. |
| News | No line under the title; the first news 16 px below it. |
| The other way | Three decisions had not reached the app. The welcome on the home page is a part like the others, 32 px above what follows, in every theme (before, only its own 24 px stood between them). "Edit" and "Delete" in the list of servers, "Check again" in the notice of an invitation and the two buttons for an e-mail address still to confirm are small buttons like the others (0.8rem at the sides, 44 px high in every theme). In Daylight the arrow of a select has the grey of its line. |
| In the rules | The texts of error pages, the example in an empty field, and where an age has a dotted line stand in [docs/design/daylight.md](../../docs/design/daylight.md). |
| Checks | `design/_tools/test_pages.py` (`AsTheAppDecidedTest`, and the tests of each page), `design/_tools/test_as_the_app.mjs`; in the app `tests/e2e/home.spec.ts` ("what follows the welcome"), `tests/Twig/SmallButtonTest.php`, `tests/e2e/daylight_pages.spec.ts` ("the arrow of a select") |
