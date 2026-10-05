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
`docs/patterns/add-scss-theme.md`). Not in the app yet: the result as a sentence, the form
improvements, the footer groups. ("Online now", the pagination of the player list and
the rank images are in by now.)

The rank images replace the earlier letter badges (A–D, N). They are the league's own
images, redrawn as SVG (`assets/images/ranks/*.svg`, from the proposal
`design/proposals/daylight-data-2`), and they stand next to the number. The PNG
originals stay next to them.

## Decisions from the review (2026-09-27)

On the [review](REVIEW.md):

| Point | Decision |
|---|---|
| Duplicate news, meta sentence in the hero, "8 players" vs. 6 chips, "Create a team" for logged-out visitors, "· 30 min" line break | Fixed (mockup). |
| Hero text | Fixed: "Welcome to …" plus one sentence about the league. In the app it comes from translations (`home.hero.*`); it becomes editable in a CMS only with CMS blocks. |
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

Still open:

- The header band for admins (seven entries) wraps onto two lines at 1024 px; this was
  already the case before.
- Copy: "Login" instead of "Log in"; "Home" in the navigation (in the mockup the logo is
  home).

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
