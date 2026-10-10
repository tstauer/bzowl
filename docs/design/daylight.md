# Daylight Design System

Daylight is the adopted design system of BZOWL: plain talk in daylight, navigation in
thumb reach. This file holds the binding rules. The implementation is the theme
`daylight` in `assets/styles/themes/_daylight.scss`; the reference mockup (target
state, specimen, decision log) lives in `design/daylight/` — see
[`design/README.md`](../../design/README.md).

Read this before changing templates, components, or the `daylight` theme. When a rule
and the mockup disagree, this file wins; update the mockup afterwards.

## Rules

| Rule | Meaning |
|---|---|
| Ultramarine orients, tangerine means "you / here / act" | Ultramarine: header band, links, info, structure. Tangerine: the one main action of a view, the current place (active nav entry), "New", the winner, and everything that concerns the viewer. Counts are tangerine only when they concern the viewer (unread); other tallies stay neutral. |
| One main action per view | It is tangerine (Reply, Save result, Edit on detail pages). Further actions are ultramarine outlines, Cancel is a link. Red means delete or error only. |
| Symbols sparingly | Buttons are text. A symbol only where it says more than the text (trash on Delete, Log in in the header band) or helps recognition: navigation (header band and tab bar), the Inbox/Sent folders, the trophy on "Winner". An × on a chip removes it and always carries a label ("Remove vhackett"). |
| Back is navigation | Every sub page has a breadcrumb instead of a "← Back to …" button. Edit and Delete sit in the page head beside the title (below it on phones); Delete keeps extra distance. Exception: a message puts Reply, Reply to all, and Delete below its text. |
| Legibility before style | At least 17 px body text (18 px from `md`), 1.6 line height, small print not below 14 px, 44–48 px touch targets. Reading text stops at 65 characters. |
| Mono digits for compared numbers | Ratings, scores, activity, ranks use Atkinson Hyperlegible Mono. Times and dates do not. |
| Status in words | Unread is a "New" label, the winner is "Winner", errors name the field and the fix. Colour and icons only reinforce. Rating changes carry arrow, sign, and colour together: a gain is green, a fall is plum, because red means delete or error only. The arrow is an icon drawn as a mask in the colour of the change; screen readers hear the sign. |
| Dates day first, in the viewer's zone | "Sun, 27 Sep 2026, 01:30 UTC+2", short "27 Sep" — everywhere the same, never "Sep 26" or ISO in the UI. Every clock time carries its zone as UTC±n ("UTC", "UTC+2", "UTC−4", "UTC+5:30"); relative times ("1 min ago") and bare dates do not. The UTC time is one hover or tap away. Details: [patterns/add-twig-template.md](../patterns/add-twig-template.md#dates-and-times). |
| Optional in words | Required is the default: a required field carries no mark in its label (and `required` or `aria-required` in the markup). An optional field says "optional" after its label, in muted text. No asterisks. |
| Cards only for things | A match, a message, a widget, a form section may be a card. Lists and tables are one surface with rows — no stripes. |
| Tints only for status | Light background tints exist only for notices (info, success, warning, error) and selection, never as decoration. Chosen chips and the highlighted suggestion in a picker count as selection. |

## Pickers

One widget chooses players or teams everywhere: message recipients and match
participants. It is symfony/ux-autocomplete (Tom Select); the mockup uses Tom Select's
class names, so its CSS carries over to the app unchanged.

| Part | Rule |
|---|---|
| Field | Looks like a text input (Control border, at least 48 px high). Chosen entries sit in it as chips, the typing cursor follows them. A hint below says what to type. |
| Chip | Sky tint, avatar initial (player) or `users` icon plus "team" (team), bold name, × with a 44 px hit area. |
| Suggestions | A list right below the field, in the page flow, so on phones it never hides under the tab bar. Rows 48 px with avatar, callsign (matched letters bold), and a meta line (player: team or "no team"; team: "n members"). The highlighted row is sky with an ultramarine bar. Chosen entries do not show up again. |
| Search | From the first letter (callsigns can be very short). Exact match first, then names that start with the text, then names that contain it; alphabetical within each step. Only who can receive it: never yourself, no inactive players, no deactivated teams, no teams without members. |
| Groups | Where it helps, suggestions come in groups, each ranked on its own: in "To", "Players" before "Teams" (at most five players and three teams, so both fit a phone screen); in a match side, "Members of {team}" before "Other players". With an empty field, the members show up alone, followed by "Type a callsign to find other players." |
| States | "Searching…", "No player matches “xq”.", and errors like every field (red border, message that names the fix, summary on top). |
| Keyboard | ↑/↓ moves, Enter adds and keeps the list open with an empty field, Backspace in the empty field removes the last chip, Esc closes. |
| Messages | One field "To" for players and teams, required: at least one recipient. Team chips carry the `users` icon and "team". Hint: "Type a callsign or a team name. Every member of a chosen team gets their own copy." |
| Matches | The same widget, players only. |

## Colour

| Token | Hex | Role |
|---|---|---|
| Ultramarine | `#2d3ec9` | Header band, links, info |
| Ultramarine deep | `#1f2c99` | Hover, focus ring |
| Tangerine | `#ff8c24` | Main action, login, winner, "New" — always with dark ink |
| Tangerine edge | `#b35400` | Border of tangerine surfaces on white (≥ 3:1) |
| Night blue (ink) | `#171a2b` | Text |
| Slate (muted) | `#4e5470` | Secondary text |
| Morning air (page) | `#f4f6fc` | Page background |
| White (surface) | `#ffffff` | Lists, cards, forms |
| Sky | `#e6eaff` | Selection, info notice, neutral counts |
| Control | `#6b7190` | Form borders |
| Signal red | `#c42b2b` | Errors, delete |
| Leaf green | `#137a3a` | Rating gains, always with ↑ and + (5.4:1 on white, 4.54:1 on the sky hover tint, so that tint must not get darker); also the success button. Token: `--rating-up-color` |
| Plum | `#8e2c74` | Rating falls, always with ↓ and − (7.6:1 on white, 6.4:1 on sky); it stays apart from the green of a gain for red-green colour vision deficiency. Token: `--rating-down-color` |

Tangerine is 2.3:1 on white: it never carries text itself and always gets ink and the
darker edge. All text pairs reach WCAG AA or better; the theme file lists the ratios.

## Typography

- **Atkinson Hyperlegible Next** (variable, `wght` 200–800, normal and italic) for
  everything; **Atkinson Hyperlegible Mono** for compared numbers.
- Self-hosted in `assets/fonts/` (SIL OFL 1.1), so the CSP needs no change.
- The header navigation keeps a fixed 16 px so seven entries fit one row from `lg`.

## Mobile

- Header band: logo and Login (tangerine), signed in: inbox and avatar. The logo is
  the way home; the navigation has no "Home" entry.
- Below `lg` a bottom tab bar with icon and label; the active entry has a tangerine
  bar and bold label. At most five slots — the fifth ("Menu") opens the rest.
- Buttons stand at the end of a form; no sticky action bar above the tab bar.

## Rank images

A rating shows the league's rank image next to the number
([`templates/components/rating.html.twig`](../../templates/components/rating.html.twig)):
one image per 100 points, from 700 (below 800) to 1900 (1900 and above). The number
carries the value; the image only helps scanning and is hidden from screen readers.

- **Files:** `assets/images/ranks/{step}.svg`, vectors redrawn from the original PNGs,
  which stay next to them as the source artwork.
- **Colour per theme:** the images are a CSS mask
  ([`assets/styles/components/_rank.scss`](../../assets/styles/components/_rank.scss))
  that lets `--color-rank` show through. It is the text colour unless a theme sets its
  own; Daylight uses ink. Browsers without masks paint nothing, and the number stays.
- **No official match yet:** the team has the default rating every team starts with
  (1200) and shows its image like any other rating. There is no separate "not rated"
  state: one path in the template, no extra flag to carry and test.

## Match list

- One table with a row group per match: a date row (date link, labels, a note) on the names'
  edge, then one row per team by place. The numbers stand together at the right edge, each
  under its own header: Score, Rating after, Change; the team column takes the rest. It never
  restacks; below 37.5 rem the rating and the change leave.
- The winner: bold name, the score on a tangerine tile with the darker edge, and ", winner"
  for screen readers. A draw marks nobody and says "Draw" beside the date.
- Rating after: rank image and the number in regular mono. The winner's name and score are
  the bold things of a row.
- Change: the news of a match, so it has the rating's size: bold mono in the gain or fall
  colour, with its arrow right before the sign. A zero change is muted, and mutes the rating.
- The pointer tints the team row it is on, because a name and its numbers stand far apart on
  wide screens; keyboard focus tints the whole match. On the tint, links take their hover
  colour.
- Design and reviews: [design/proposals/match-list](../../design/proposals/match-list/README.md).

## Match page

- The results table follows the room it has. Phones: one card per team. Tablets: five
  columns (#, Team, Score, Rating, Color), with the players on a second line under the team
  name. From a table width of 56 rem: six columns, the players in the last one.
- Scores and ratings always stand in columns on tablets and desktops, so any number of teams
  compare at a glance.
- A team with nobody recorded has no players line on tablets, and a dash in the Players
  column of the wide table.
- Design and options: [design/proposals/match-results-players](../../design/proposals/match-results-players/README.md).

## Related

- Theme mechanics and hooks: [patterns/add-scss-theme.md](../patterns/add-scss-theme.md)
- Template conventions (breadcrumb, page actions): [patterns/add-twig-template.md](../patterns/add-twig-template.md)
