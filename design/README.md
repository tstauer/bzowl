# Design: reference mockup

This is the **reference mockup** of the adopted design system **Daylight**: example
pages, a specimen and renders, generated from shared markup. It shows the target state;
the app is not there everywhere yet.

| What | Where |
|---|---|
| Binding rules (colours, typography, actions, dates …) | [`docs/design/daylight.md`](../docs/design/daylight.md) |
| Implementation in the app | `assets/styles/themes/_daylight.scss` (theme `daylight`) |
| Mockup, decisions, review | [`daylight/README.md`](daylight/README.md), [`daylight/REVIEW.md`](daylight/REVIEW.md) |

If the mockup and the rules contradict each other, the rules apply, and the mockup is
brought in line.

## Layout

```
design/
  _tools/
    build.py     generator: shared markup → daylight/pages/*.html + specimen
    data.py      demo data (reference time Sun 27 Sep 2026, evening)
    base.css     shared structure + accessibility basics (copied)
    menu.js      navigation disclosure
    scroll-region.js  wide tables: tab stop and edge shadows, as on the website
    rline-tooltip.js  the rating line's tooltip per match step
    shots.mjs    renders via the Playwright container
    contrast.py  WCAG contrasts for the specimen table
    test_pages.py  checks of the parts taken over from a proposal
    test_wide_tables.mjs  browser check of the wide tables (Playwright container)
    test_teams.mjs  browser check of the team list (Playwright container)
    test_players.mjs  browser check of the player list (Playwright container)
    test_match.mjs  browser check of the match page (Playwright container)
    test_rating_line.mjs  browser check of the rating line's labels (Playwright container)
    test_fonts.mjs  browser check of the scaled Verdana fallback (Playwright container)
    test_forms.mjs  browser check: form fields stay inside their cards (Playwright container)
    test_account_menu.mjs  browser check of the account menu behind the avatar (Playwright container)
    test_ranks.mjs  browser check: blocked rank files change nothing; ink, and CanvasText in forced colours (three engines)
    test_flags.mjs  browser check: a flag that does not load keeps its size (three engines)
    test_team_picture.mjs  browser check: a team picture that does not load keeps its box, nothing behind it (three engines)
    test_player_picture.mjs  browser check: a player's picture that does not load keeps its box, nothing behind it (three engines)
    test_messages_unread.mjs  browser check: unread rows in the inbox have bar, tint, bold subject, "New" at the end
    fallback_metrics.mjs  measures the Verdana fallback; needs Verdana in var/fonts/ (see the file)
    icons/       Lucide icons (the same library as in the app)
    demo/        pictures players uploaded, drawn for the demo
  daylight/
    system.json  palette, texts, principles
    css/system.css
    README.md  REVIEW.md
```

Only the sources are in the repository. Generated and ignored by Git are
`daylight/index.html` (specimen), `daylight/pages/`, `daylight/css/base.css`,
`daylight/css/specimen-swatches.css`,
`daylight/fonts/` (a copy of `assets/fonts/`), `daylight/js/` and `daylight/shots/`.

Generate:

```bash
python3 design/_tools/build.py
```

```bash
docker compose exec -T playwright node design/_tools/shots.mjs
```

Check (builds first):

```bash
python3 design/_tools/test_pages.py
```

```bash
docker compose exec -T playwright node --test design/_tools/test_wide_tables.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_teams.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_players.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_match.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_rating_line.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_fonts.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_forms.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_ranks.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_flags.mjs
docker compose exec -T playwright node --test design/_tools/test_team_picture.mjs
docker compose exec -T playwright node --test design/_tools/test_player_picture.mjs
```

```bash
docker compose exec -T playwright node --test design/_tools/test_messages_unread.mjs
```

Then open `design/daylight/index.html` in a browser; the renders are in
`design/daylight/shots/{mobile,desktop}/` (iPhone 14 @2x and 1280 px).

## Markup proposals: state in the app

The example pages use improved markup. These points apply to every theme; a theme alone
cannot produce them.

| # | Proposal | State |
|---|---|---|
| 1 | Login as a button in the header, always visible on phones; when logged in, inbox + avatar | done (Daylight) |
| 2 | Five main entries; "Home" is the logo, "PM" in the account area; CMS pages in the footer | open |
| 3 | Footer with league links, theme picker, "Signed in as … · Log out" | open |
| 4 | Breadcrumbs instead of "← Back to …", actions in the page head | done |
| 5 | Team table with a rank column, rank images, a real table on phones | partly (rank images next to the rating) |
| 6 | "Online now" at the top of the players page (website and game servers) | partly (website only) |
| 7 | Match page: result as a sentence, scoreboard, line-ups with rating changes | open; until then the app keeps one results table, and on tablets it shows the players on a line under the team name (2026-10-10, [proposal](proposals/match-results-players/README.md)) |
| 8 | Match form: fieldsets, type as choice cards, team colour as a radio group, players by picker (team members first), error summary | open |
| 9 | Messages: unread in words, recipients as chips, thread | partly |
| 13 | "New message" / "Reply" form: one "To" field for players and teams (suggestions grouped), "Send message" entry on the player and team pages | done (picker, entry points, reply with the original; the app's card layout stays) |
| 10 | Home page from CMS blocks with widgets | partly: the hero is gone; a short welcome with "Browse teams", the news (newest in full, plus entries up to 14 days old), Your team, and Latest results are in (2026-10-19); Online now, Top teams, and CMS blocks are open |
| 11 | Page head with `<h1>` and an introduction on every list (Teams, Matches, Players) | open; today the `<h1>` is missing there |
| 12 | One date format (day first) through a shared Twig filter | done (`time_tag()`, shown in the viewer's time zone, UTC±n) |
| 14 | Match list: one table, a row group per match headed by its date, one row per team by place (2 … n teams), winner marked; score, rating after the match, and its change in their own columns at the right edge | done (2026-10-09, the number columns 2026-10-10; mockup page `matches`, [proposal](proposals/match-list/README.md)) |

## Origin

Daylight was chosen from several proposals. Taken over from the other mockups: the tab
bar up to 1024 px, "Menu" as the fifth tab, the rank images in `assets/images/ranks/`.

Fonts: SIL Open Font License 1.1 (licence texts in `assets/fonts/`); icons: ISC (Lucide).
