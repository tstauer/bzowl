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
| One main action per view | It is tangerine (Reply, Save result, Edit on detail pages). Further actions are ultramarine outlines, Cancel is a link. Red means delete, deactivate, ban, or error only. |
| Symbols sparingly | Buttons are text. A symbol only where it says more than the text (trash on Delete, Log in in the header band) or helps recognition: navigation (header band and tab bar), the Inbox/Sent folders, the trophy on "Winner", the external symbol after a link to another site. An × on a chip removes it and always carries a label ("Remove vhackett"). Icons are Lucide SVG written into the page, so they cannot fail on their own, and screen readers do not hear them (`aria-hidden`). Red does not imply an icon: the bin is for final deletion only, so Deactivate, which can be undone, is text only (the user, 2026-12-17). Every link or button with an icon has a word beside it, except the × on a chip and the envelope in the header band, which carry their name ("Messages, 2 unread"). |
| Back is navigation | Every sub page has a breadcrumb instead of a "← Back to …" button. Edit and Delete sit in the page head beside the title (16 px below it on phones, and below a match's headline up to about 832 px); Delete keeps extra distance on its line (24 px, the others 12 px); when it wraps onto a line of its own, it starts at the left edge (the user, 2026-12-17). Exception: a message puts Reply, Reply to all, and Delete below its text. A message's trail ends in "Message", not its subject: the H1 right below says it. |
| Names are links | A player's callsign or a team's name in running text is a link to its page on its first mention, so it reads as a name whatever it says ("player", "Quokka Squad"). Not when the link leads to the page itself. Table cells, a row's muted line and headings stay as they are; the row's name is its link. So do form hints and error messages (no way out of a half-filled form), and text people write themselves (news, descriptions, messages). No bold, chips or quotes: screen readers do not hear them, and quotes read as irony. |
| Addresses in written text are links | A web address (`http://` or `https://`) in the text of a message is a link, written out as it is. One of this website (exactly its host, with `http` or `https`; `www.` is another host) opens here; one of another site carries the external symbol after it, tells screen readers "(external, opens in a new tab)", and opens a new tab. Nothing else becomes a link (no bare `www.`, `mailto:` or `javascript:`). Punctuation and quotes right after an address stay outside it; a closing bracket is part of it only when the address opened it (`…/Capture_(game)`). A long address wraps anywhere; the symbol never starts a line. Snippets in the inbox and in a thread, and the quoted original under Reply, stay plain text: they sit inside a link or quote. Reference: `message`, `message-invitation`. |
| Legibility before style | At least 17 px body text (18 px from `md`), 1.6 line height, small print not below 14 px, 44–48 px touch targets. Reading text stops at 65 characters. |
| Smallest width 20rem | Every page fits 20rem: 320 px at the default text size, more with larger text. From there no page scrolls sideways; a wide table scrolls in its own box. No `min-width`: a narrower screen (a phone with zoom) gets the same layout, without promise. Checked on every page by `tests/e2e/min_width.spec.ts`; a new page goes into its list. |
| Mono digits for compared numbers | Ratings, scores, activity, ranks use Atkinson Hyperlegible Mono. Times and dates do not. |
| A shared rank or place | Repeats its number: "6" on four teams of the league table, "2nd" twice on a match page. No "=6": many do not know it, and in small type it reads as a minus. |
| Status in words | Unread is a "New" label, the winner is "Winner", errors name the field and the fix. Colour and icons only reinforce. Rating changes carry arrow, sign, and colour together: a gain is green, a fall is plum, because red means delete, deactivate, or error only. The arrow is an icon drawn as a mask in the colour of the change; screen readers hear the sign. |
| Dates day first, in the viewer's zone | "Sun, 27 Sep 2026, 01:30 UTC+2", short "27 Sep" — everywhere the same, never "Sep 26" or ISO in the UI. Every clock time carries its zone as UTC±n ("UTC", "UTC+2", "UTC−4", "UTC+5:30"); relative times ("1 min ago") and bare dates do not. A date with a clock is two parts: the date, and the clock with its zone. Neither breaks inside; a line breaks only between them. A date without a clock is one part (`tests/e2e/local_time.spec.ts`, "A date without a clock"). Which part comes first, and what leads from one to the other (the comma), is decided where the date is written, never in a template or a style sheet: another language may put the clock first. The UTC time is one hover or tap away; a dotted line under the time says so, but not in a link. An age has it only where a tap shows its time ("last seen 2 min ago"), not beside its own date. Details: [patterns/add-twig-template.md](../patterns/add-twig-template.md#dates-and-times). |
| Optional in words | Required is the default: a required field carries no mark in its label (and `required` or `aria-required` in the markup). An optional field says "optional" after its label, in muted text. No asterisks. A field that counts only with one answer has no such word; its hint says when it counts ("Last day" of a ban; the user, 2026-12-23). |
| Errors at the field | An error stands right below its field, the field's hint below the error; a group's error stands at the end of the group, then its hint. The field is marked invalid (`aria-invalid`) and points to its error, then its hint (`aria-describedby`), so a screen reader reads them with the field, in the order shown. A group of controls (radio buttons, a duration, the teams of a match) is a `fieldset` named by its `legend`, drawn without a frame; the fieldset points to its error and hint, and its own controls carry the invalid mark. After a refused save, the summary on top has the focus, whether fields or the whole form were refused (see "Refused as a whole"). For each field it names the label, then repeats the field's message unchanged, as a link to the field: "Name: “Leffler-Stark” is already a team. Choose another name." One text for one problem, never a second wording (the user, 2026-12-10). |
| Example in an empty field | Stands in a grey of its own, so it can be read (at least 4.5 : 1) and does not look typed (the user, 2026-12-31; `tests/e2e/theme_contrast.spec.ts`, "the example in an empty field"). |
| Refused as a whole | When the website refuses a form for a reason no field holds (the one-time key, or the check that the form comes from this website), the summary on top of the form says so, in one text for every form: "Nothing was saved: this form had expired. Everything you entered is still here, so send the form again." It has no link, since no field holds the problem. Everything typed stays. The summary has the focus (`tabindex="-1"` and `autofocus`, the alert on its inner part, to keep it from being read twice). The browser decides when the focus ring shows (`:focus-visible`: after a keyboard send, and on a page loaded without scripts), in the standard focus style, never as a box-shadow. When a field is refused too, only the field errors show, since the form sent back works on the next send; any other problem of the whole form keeps its own message in the summary. |
| Error pages | The title names what happened, the sentence below it says what to do next: check the address, log in, tell an admin, or try again. Not "may not", which also reads as "perhaps not" (`tests/e2e/error_pages.spec.ts`). |
| A title stands close | 16 px under the breadcrumb, and 16 px above the form, the tabs or the cards it names, at every width. The text under the team list's tabs has 16 px above and below too (the user, 2026-12-18). After a sentence under the title, and before a section with a heading of its own, the usual distance between parts (the user, 2026-12-17). |
| Room above the footer | 64 px, twice what parts a page, on every page and at every width, whatever comes last (the user, 2026-12-24). |
| Room in the footer | 24 px above and below what it says, at every width and in every theme (2026-12-31). Measured to the letters of the first line, not to a link's taller touch target; fonts differ by up to 2 px (`tests/e2e/daylight_pages.spec.ts`, "the footer has 24 px"). |
| Cards only for things | A match, a message, a widget, a form section may be a card. Lists and tables are one surface with rows — no stripes. The heading of a part of a page stands on the page, its content on one surface under it; never a frame within a frame. |
| Tints only for status | Light background tints exist only for notices (info, success, warning, error), selection, and unread messages in the inbox (see [Inbox](#inbox)), never as decoration. Chosen chips and the highlighted suggestion in a picker count as selection. |

## Pickers

One widget chooses players or teams everywhere: message recipients and match
participants. It is symfony/ux-autocomplete (Tom Select); the mockup uses Tom Select's
class names, so its CSS carries over to the app unchanged.

| Part | Rule |
|---|---|
| Field | Looks like a text input (Control border, at least 48 px high). Chosen entries sit in it as chips, the typing cursor follows them. A hint below says what to type. |
| Chip | Sky tint, avatar initial (player) or `users` icon plus "team" (team), bold name, × with a 44 px hit area. |
| Suggestions | A list right below the field, in the page flow, so on phones it never hides under the tab bar. Rows 48 px with avatar, callsign (matched letters bold), and a meta line (player: team or "no team"; team: "n members"). The highlighted row is sky with an ultramarine bar. An unread message in the inbox looks alike on purpose, with a lighter tint; there it means unread, not selection (the user, 2026-11-12). Chosen entries do not show up again. |
| Search | From the first letter (callsigns can be very short). Exact match first, then names that start with the text, then names that contain it; alphabetical within each step. Only who can receive it: never yourself, no inactive players, no deactivated teams, no teams without members. |
| Groups | Where it helps, suggestions come in groups, each ranked on its own: in "To", "Players" before "Teams" (at most five players and three teams, so both fit a phone screen); in a match side, "Members of {team}" before "Other players". With an empty field, the members show up alone, followed by "Type a callsign to find other players." A screen reader hears the groups' names (`tests/e2e/messages.spec.ts`). |
| States | "Searching…", "No player matches “xq”." (a screen reader hears it once the answer is in), "Could not load the names. Type again to retry." when none came (`tests/e2e/messages.spec.ts`), and errors like every field (red border, message that names the fix, summary on top). |
| Keyboard | ↑/↓ moves, Enter adds and keeps the list open with an empty field (while it is still searching, Enter does nothing: the list is that of the letters before; `tests/e2e/match_players.spec.ts`; an answer for letters no longer in the field is dropped; `tests/e2e/messages.spec.ts`), Backspace in the empty field removes the last chip, Esc closes. |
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
| Unread row | `#eef1fb` | Unread message in the inbox, with the ultramarine bar (ink 15.3:1, slate 6.6:1). Token: `--c-unread-row` |
| Control | `#6b7190` | Form borders |
| Signal red | `#c42b2b` | Errors, delete, deactivate |
| Leaf green | `#137a3a` | Rating gains, always with ↑ and + (5.4:1 on white, 4.54:1 on the sky hover tint, so that tint must not get darker); also the success button. Token: `--rating-up-color` |
| Plum | `#8e2c74` | Rating falls, always with ↓ and − (7.6:1 on white, 6.4:1 on sky); it stays apart from the green of a gain for red-green colour vision deficiency. Token: `--rating-down-color` |
| Draw slate | `#8a8fa8` | The drawn slice of the record pie (3.19:1 on white). A cool grey: a warm grey looks like the green to red-green colour vision deficiency. The won and lost slices use leaf green and plum. Tokens: `--outcome-won`, `--outcome-drawn`, `--outcome-lost` |

Tangerine is 2.3:1 on white: it never carries text itself and always gets ink and the
darker edge. All text pairs reach WCAG AA or better; the theme file lists the ratios.

## Typography

- **Atkinson Hyperlegible Next** (variable, `wght` 200–800, normal and italic) for
  everything; **Atkinson Hyperlegible Mono** for compared numbers.
- Self-hosted in `assets/fonts/` (SIL OFL 1.1), so the CSP needs no change.
- The header navigation keeps a fixed 16 px so all its entries fit one row from `lg`.
- Without the web font (blocked, or while it loads), Verdana stands in scaled to the
  room Atkinson Hyperlegible Next takes ("Atkinson Hyperlegible Next Fallback":
  `size-adjust` 86.8 % regular, 83.8 % bold, the web font's ascent and descent), so a
  page keeps its line breaks and nothing grows out of its place. Plain Verdana follows
  for where `local()` is refused, then the system font. The mono fallback stays
  unscaled; it is narrower. Measure again with `design/_tools/fallback_metrics.mjs`
  when the font changes.
- The upright Latin face of Atkinson Hyperlegible Next loads together with the stylesheet
  (`rel="preload"` in `templates/base.html.twig`, in Daylight only), so text rarely shows
  in the stand-in first and moves. The other faces load when a page uses them.

## Focus

- Whatever has the focus shows one frame: 3 px, ultramarine deep (white on the header
  band), 2 px off, always an `outline`, never a shadow alone. A field keeps its own line
  under it, red with an error (the user, 2026-12-19).
- A choice on a card has the frame around the whole card (the user, 2026-12-19).
  Without a card it goes around the button and its text, as far as a click hits (the
  user, 2026-12-23).

## Corners

- The corners go with the size of a thing (the user, 2026-12-24): 22 px for a card that
  stands on the page; 12 px for a smaller box and for what is as tall as a button
  (notices, choice cards, the bar of tabs, the preview, the facts of a message, line-ups,
  players online, menus, buttons, page numbers); 10 px for fields and what stands beside
  them (color choices, a team's initials, the text in the preview); 8 px for tags and the
  chosen tab.

## Width

- The content column is 1216 px wide at most (80 rem with its gutters), the same as the app's
  other themes (the user, 2026-12-12).
- Up to there header, content and footer use the whole window: 16 px stay free on each side,
  from 768 px on 32 px. No steps between, in every theme (the user, 2026-12-24).
- On a phone on its side the header band and the tab bar reach the edge of the screen; what is
  read or tapped stays 16 px clear of the cut-out. There the band is 64 px high, as on a phone
  upright, not 76 px (the user, 2026-12-28).
- Prefer a layout rule without a measured width, one that lets the content decide: it holds
  in every theme, with larger text, and with longer words. Where a width must be taken from
  how wide a text runs, check it in every theme before you propose it
  (`tests/e2e/tools/theme-shots.mjs`), and say in which themes and browsers you checked. The
  themes differ in font and in the padding of table cells, and the test browsers draw a
  stand-in for the fonts they lack (Verdana, Helvetica Neue, a phone's system font).
- A team name or a callsign never leaves its box and never makes the page scroll sideways,
  in a heading, a note, a card, a caption or a link: it stays whole while it fits its line
  and breaks where it does not. How many lines it takes is free; no dots, no added sign,
  and a linked name keeps its underline (the user, 2026-12-29). Three places have one line
  only and cut a name with "…": the callsign in the header, the team in the account menu, and
  a chosen entry of a picker (the user, 2026-12-29).

## Mobile

- Header band: logo and Login (tangerine), signed in: inbox and avatar. The logo is
  the way home; the navigation has no "Home" entry. Signed in, the entries end with
  Server Tracker: without a server on it nothing else leads there, and admins add the
  first one on it.
- The avatar (with the callsign from 80em, "…" after 8rem) opens the account menu on
  every width: "Signed in as <callsign>", My profile, My team (only on a team), Team
  invitations (always), E-mail notifications (only where the website can send e-mail), Pages
  (admins), Log out.
  A disclosure with a list of links, not `role="menu"`; Escape, a click outside or
  focus leaving closes it. The footer says nothing about the session.
- The envelope is the way to the messages on every width; the menu has no entry for them
  (the user, 2026-12-12).
- The footer starts with links to the pages the league wrote, "Rules" and "FAQ" first; admins
  also see the ones without a text, marked "empty" (the user, 2026-12-25).
- Below them stands the zone every time on the page is shown in, "Times in
  Europe / Berlin (UTC+2)", and, for who is signed in, "· Change" to the profile (the user,
  2026-12-16). The browser fills in the zone, so the page stays the same for everyone.
  The line is small (15 px), its link blue as any other (the user, 2026-12-21).
- A time zone is written as the time zone field lists it, "America / New York" for
  `America/New_York`, wherever it shows (the user, 2026-12-16).
- The inbox shows the unread count in a tangerine badge, none while nothing is unread.
  From 100 on the badge says "99+", so it never grows past three characters; the link's
  name keeps the count ("Messages, 120 unread").
- The page carries the envelope without a number, the same for every signed-in player;
  the browser adds the count it remembers before the page is painted, so the number never
  flashes between pages (the user, 2026-12-16). It asks again when the count is 5 minutes
  old, only while the tab is visible; a tab shown again asks at once when its last check
  is that old. The message pages bring the new count along, so reading a message lowers
  the number at once. A check that fails shows a grey "?" ("Messages, could not check for
  new ones"), the next success the count again; no "Try again". A new count is not
  announced: the link's name carries it (the user, 2026-11-12).
- No number without a login: it goes after a logout and when the login has ended, and it
  never shows to another player in the same browser.
- Below `lg` a bottom tab bar with icon and label; the active entry has a tangerine
  bar and bold label. At most five slots — the fifth ("Menu") opens the rest.
- Buttons stand at the end of a form; no sticky action bar above the tab bar.
- A form field fits its column, not its content (`min-width: 0`): a date field is no
  wider than its card on a 320 px phone.
- Field labels at the hint's size in medium weight, 1 px Control borders, a Control-grey
  arrow on a select; 8 px from label to field to hint, 24 px to the next field (the user,
  2026-12-16).

## Rank images

A rating shows the league's rank image next to the number
([`templates/components/rating.html.twig`](../../templates/components/rating.html.twig)):
one image per 100 points, from 700 (below 800) to 1900 (1900 and above). The number
carries the value; the image only helps scanning and is hidden from screen readers.

- **Files:** `assets/images/ranks/{step}.svg`, vectors redrawn from the original PNGs,
  which stay next to them as the source artwork.
- **Written into the page:** each image is its file's SVG, without its title: the number
  beside it says it, and a title would be a tooltip and part of the row's text. No file of
  its own is loaded, so a blocked or missing file changes nothing on the page (checked in
  Chromium, Firefox, and WebKit). No recoloured copies of the files.
- **Colour per theme:** the image's shape takes `--color-rank`, the text colour unless a
  theme sets its own; Daylight uses ink. In forced colours it takes the system's text
  colour (`CanvasText`).
- **No official match yet:** the team has the default rating every team starts with
  (1200) and shows its image like any other rating. There is no separate "not rated"
  state: one path in the template, no extra flag to carry and test.

## Flags

A player's country shows as its flag (`lipis/flag-icons`, 4:3), always at a fixed size:
20 × 15 beside the country name in lists, 28 × 21 beside the callsign in the player's head.

- **Alt text:** beside the country name it is empty, so a screen reader does not hear the
  country twice; alone in the head it names the country ("Germany", not "Germany flag").
- **Does not load:** the browser shows its own sign in the same box (an empty frame, a
  broken-picture icon, a "?"), so the page says honestly that a picture is missing and
  nothing moves. No script hides it; the country stands in words beside it or in "Country".

## Team pictures

A team shows the picture uploaded on this site, else its initials on a sky tile; never a
picture from another site.

- **Alone in a fixed box:** 64 × 64 on the team page and its edit page, with no initials
  behind it; the alt text is empty, as the team's name stands beside it.
- **Initials from the name:** letters and digits count, everything else parts the words;
  the first letter of the first two words, or the first two letters of a single word, in
  capitals ("Treutel-Olson" TO, "Owlbears" OW, "42 Clan" 4C). Nothing to enter per team
  (the user, 2026-11-13).
- **Does not load:** the browser shows its own sign in that box, as for flags; no script
  hides it, and nothing moves.

## The league's own texts

Admins edit them where they read them, as on the old bzowl; no admin area (the user, 2026-12-25).

- "Edit" (tangerine) in the head of a page, "Edit welcome text" (outline) in the head of the
  home page, and the overview "Pages" from the account menu.
- The field stands left and the preview right from 64em; below that, the preview follows Save,
  so a long text does not push the button away.
- A text of the old website, or the text another admin saved first, takes the place on the
  right; the preview then stands below the field. On phones a link leads to it, and one back.
- Boxes with a text scroll on their own (38 rem at most) and are named tab stops.
- A heading in a text belongs to what follows it: 24 px above it, 8 px below; so also in news
  and descriptions (the user, 2026-12-26). `#` is 1.5 times the size of the text, `##` 1.2
  times, smaller ones are as large as the text and bold. In the welcome text both are 20 px
  ("Home page"); its preview shows it in the look of the home page.
- In a team's description `#` is an `<h3>`, below "About the team". Headings there are as large
  as the text and bold.
- "Pages" has "Add page" (tangerine) in its head, and Edit, Rename, and Delete in each row, on
  phones under the name. Home has Edit only, "Rules" and "FAQ" have no Delete.
- A page has a name and an address, two fields as on the old bzowl. "Rules" and "FAQ" keep
  their address and show no field for it. Changing an address breaks old links; the hint says
  so (the user, 2026-12-25).
- Delete is final, versions included. Its page says so. For a page with a text written here it
  names the way that keeps them: empty the text (the user, 2026-12-25).
- "Older versions" is folded under the form. A version opens in a new tab, in the same form,
  with the current text beside it; saving brings it back. One of the old website can only be
  read and copied from (the user, 2026-12-25).

## Pictures from other sites

Pages show pictures from this website only (`img-src 'self'`).

- **In a description:** no pictures, from this website or another; the team picture is
  uploaded on its own (the user, 2026-11-26). The preview on the edit page names a
  picture instead of showing it ("Picture not shown: “Our crest” from i.imgur.example.
  Pictures are removed when you save; …"), and saving removes it.
- **Still in an older description:** one from another site is blocked by the browser,
  which shows its own sign with the alt text, as for any picture that does not load;
  nothing of the site's own. The next save removes it.
- **In news:** no pictures either; saving removes them, and the hint under the text no
  longer offers them (the user, 2026-11-28). An older entry keeps its pictures until it is
  saved again.

## Player pictures

A player shows the picture uploaded on this site, else the initial on a sky disc.

- **Alone in its round box:** the picture has the avatar's size wherever it stands, with
  no initial behind it; the alt text is empty, as the callsign stands beside it.
- **On the player page too:** before the callsign in the head, at the size of the lists,
  never large among the facts (the user, 2026-11-28).
- **Does not load:** the browser shows its own sign in that box, as for team pictures; no
  script hides it, and nothing moves.

## Inbox

An unread message is marked as the app marks it (the user, 2026-11-12):

- **Unread:** a 4 px ultramarine bar at the row's start, the unread-row tint, the subject
  bold, and the tangerine "New" label at the end of the subject line. Screen readers hear
  "Unread:" before the subject; the label is hidden from them.
- **Read:** no bar, no tint, the subject in regular weight.
- **To the list's edges:** tint and bar reach the list's sides (and its top or bottom
  when the row is first or last); the list's round corners clip them. Avatars stay in
  line with read rows.
- **The bar is a border**, not a shadow, so forced colours keep it.
- **Two bars, two meanings:** ultramarine at a row's start is unread; tangerine is "Your
  team" (see [Lazy parts](#lazy-parts)).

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
- After deleting a match, the admin who deleted it finds a green notice under the page head
  for 15 minutes: "Match #20 was deleted", "It was played on Sat 26 Sep, 19:30 UTC.", the
  time as the list shows it and kept on one line. "The ratings of all later matches were
  recalculated." follows only for a rated match. No teams, no score, no undo. Decisions and
  pages: `design/daylight/README.md`, "Matches: a notice after deleting a match".
- Before that, the page that asks shows the match as a row group of the list and who entered
  it, then "What happens" and the red button "Delete match #20". It says only what deleting
  this match does: the ratings line for a rated match (only its players where a side has no
  league team), the season line for an official match of two or more league teams and nobody
  else. Decisions and pages: `design/daylight/README.md`, "Matches: the page
  that asks before deleting".
- Design and reviews: [design/proposals/match-list](../../design/proposals/match-list/README.md).

## Sides without a league team

- A side without a league team is named after its color: the dot and "Red", never a link and
  never "no team". The word is always there; the dot alone says nothing to somebody who
  cannot tell the colors apart. The dot never leaves its word on another line.
- In a headline, a heading, or a sentence only the word stands, without the dot.
- The name is the color, so no second "Red" stands beside it, as a team's color does.
- The match list says "Only players rated" for an official match of a team against a color
  with players on both sides, and "Not rated" when nobody was rated. The match page says why
  under the result.
- The team page's record names a match against a color among those not counted ("9 Dec,
  against Red"), and the table of opponents leaves it out. The player page counts it.
- League teams are underlined on the match page: beside a "Red" that leads nowhere, a team
  has to look like the link it is.
- Decisions and pages: `design/daylight/README.md`, "Sides without a league team".

## Match page

- The head names type, date, length, server ("Server: Owl CTF"), and map ("Map: hix") in one
  line. Where the content is narrower than 53rem, and at every width when there is a server or
  a map, the date has a line
  of its own under the others: the viewer's zone makes it longer after the page is there, and
  nothing may move then.
- "Recording on Owl CTF: …" stands close under the entry line, without a link. The
  name of a file is exempt from the rules for dates. A match without a server, a map, or
  a recording says nothing about it. Decisions: `design/daylight/README.md`, "Match page: map and
  recording".
- The results table follows the room it has. Phones: one card per team. Tablets: five
  columns (#, Team, Score, Rating, Color), with the players on a second line under the team
  name. From a table width of 56 rem: six columns, the players in the last one.
- Scores and ratings always stand in columns on tablets and desktops, so any number of teams
  compare at a glance.
- A team with nobody recorded has no players line on tablets, and a dash in the Players
  column of the wide table.
- Design and options: [design/proposals/match-results-players](../../design/proposals/match-results-players/README.md).

## Match form

- The first section is "Time, server, and map". The server is a list of the league's servers,
  with "Not known" first. The map is a list of the maps played so far, with "Not
  known" first and "Another map…" last; that one shows the required field "Name of the map",
  without a script. Decisions: `design/daylight/README.md`, "Match form: the map".
- Two names of one map are joined on a page of their own, "Maps", in the account menu of those
  who correct matches. Decisions: `design/daylight/README.md`, "Maps: two names for one map".
- A match has two teams or more. "Add a team" stands below the teams; a league may set the
  most teams per match, and at that limit only the line "A match can have at most N teams."
  is left, no button. "Remove team N" ends each team from three teams on; with two there
  is nothing to remove, and another opponent is chosen in the Team field.
- Every side starts on "Choose a team" and with an empty score, so a forgotten field is
  noticed. "No league team" comes next, then the teams. A side without a league team needs a color, and no other side
  may have the same one; an official match needs at least one league team.
- The official card says what a match of these sides counts toward: two teams "Counts
  toward the team and player ratings.", more "Counts toward the season standings. Matches
  with more than two teams are not rated." With a side without a league team: "Counts only
  for the ratings of the players you enter, as one side has no league team.", with three
  sides or more "Does not count toward ratings or the season standings.", and without any
  league team "Needs at least one league team." Decisions and pages: `design/daylight/README.md`,
  "Matches: more than two teams in the form".

## Home page

- A short welcome (title and one sentence, from `home.intro.*`) and a "Browse teams"
  button, the way in for first-time visitors; then the data. No decorative hero: the
  brand circles went, the news and results are the page.
- A text the league wrote for its home page, such as the one taken over from its old
  website, takes the place of the sentence; title and button stay. It is shown whole, up
  to 65 characters wide, in the muted colour of the sentence. Its headings have the ink of
  the others, start at `<h2>`, and are smaller than "News" and "Latest results" (20 px).
  A long text pushes the news down; that is accepted, the league shortens it. Pictures are
  removed, as in the news. An empty text counts as none.
- News: the newest entry always, then the next ones only while they are at most 14 days
  old, three at most (`HomePageService::keepFresh()`, `NEWS_FRESH_DAYS`); "All N news"
  counts every entry. No news, no section.
- Each entry is a white card in one column across the full page width, its text too:
  title link, short date · author, then the **whole** text with its Markdown formatting, no clamp.
- Images fit the column. Headings in the text move below the entry's `<h3>` (`#` becomes `<h4>`,
  `HomePageService::shiftHeadings()`) and stay smaller than the title.
- Why: players want the current announcement readable as written (season start, rule
  change), not three cut-off teasers; old posts must not pile up above their team and the
  results. A long newest post makes the page longer on phones; that is accepted.
- Latest results: the four most recently **entered** matches (by id, not by kickoff), in
  the match-list table, so a match entered late shows up too. Its date row starts with
  "Match #N" and says "Entered N days after the match" (amber note) when it was entered
  more than 7 days after it ended (`MatchViewData::daysEnteredLate`). "Map: hix" follows
  the date, in its grey and without a link; in a narrow table (below 30rem) it starts the
  next line. An unknown map is not mentioned. The match list
  itself stays in kickoff order.
- Your team: signed-in players only, loaded on its own (see Lazy parts). Team name with
  rating and place ("rank 5 of 20"); Won, Drawn, Lost, and Official matches as numbers,
  counted over official matches between exactly two teams, the others listed as "Not
  counted"; the rating line; the last three matches played; a link to the team page.
  From `lg` it stands beside Latest results; a visitor sees Latest results alone.
- Your team in one column (below `lg`; the user, 2026-12-26): short, so Latest results
  follows within reach. Name, rating, place; "3 won · 0 drawn · 1 lost"; "Last match: won
  6:1, +24" ("1st of 3, not rated" with more teams), without the opponents; and "Rating
  history and matches", the link to the team page, which has the rest. Its room (12.25rem,
  enough for a place that wraps under a longer name) is kept while it loads and for a player
  without a team, so nothing below it moves.
- Your team on a deactivated team: a player can still be on one (a join in the very moment
  of deactivating, older data). The block has one sentence with the team as a link (its
  page stays readable; "Names are links") ("… has been deactivated. It no longer plays in the league. Leave it,
  then you can join another team or start your own.") and the button "Leave {team}" to the
  leave page, whose Cancel leads home. No numbers; "Latest results"
  marks no row as the viewer's. A team name has up to 50 characters, so a button that
  carries one takes as many lines as the text needs (`.btn--wrap`: "Leave {team}",
  "Deactivate {team}"); other buttons do not.
- No pie on the home page: the rating line is the one chart there, since how the rating
  moves matters more to a player than the shares of the record. The pie stays in the
  team page's Statistics card (see Record pie).
- The last matches (the rating ledger, also on the team page): below 30rem the Played
  column goes and its date sits under the match. Below 24rem (phones) each match takes
  the full width and its change and rating sit on a line below, under their headers, so
  no word splits and no column is cut off at 320 px. Checked by `tests/e2e/home.spec.ts`.
- Templates: `templates/pages/home.html.twig`, `templates/pages/home/`; data from
  `src/Service/HomePageService.php` and `src/Service/TeamFormService.php`.

## Rating line

- One step per rated match, in played order, against the start rating (1200) as the base
  line. Gains above the base are tinted in the gain colour, falls below it in plum. The base
  line is a reference, not a series: dashed, muted, 1.5 units.
- Labels: "1200" with "start" under it stand left of where the line begins, outside the plot,
  so they never touch it. The right strip holds only "1237 now". The change since the start
  stands in the sentence above, not in the graphic: beside the last point, "↑ +37" read as
  the last match's change. The lowest step below the start carries its number, centred under
  its point unless that would reach into the left room.
- No dates under the line: its steps count matches, not days, so dates at its ends read as a
  time axis. The note names the span instead: "one step per match, in played order, 2 Aug to
  26 Sep", as time tags with the real match times in the viewer's zone (this year's dates
  without the year, each kept on one line).
- A tooltip per match step: the mouse shows the step nearest to the pointer at once, a tap
  shows it, and a finger sliding sideways moves along the line ("#20 · Won 5:3 against
  Leffler-Stark · +14, now 1260"; on a player's page "for" their team). A touch outside,
  Escape, or a change of size closes it. No dates in it, so nothing is written in UTC. The
  texts come from one data attribute on the figure, one per rated match in played order and
  checked against the steps; the HTML is the same for every viewer. The steps are not
  focusable: keyboard and screen reader users have the sentence and the match list, so every
  fact in a tooltip is also in the page's list or one link away.
- A dot per match up to 25 matches, and only while a step is at least 8 units wide; a
  longer line is plain, like a price chart. The tooltip works the same without dots.
- The span is at least 100 points, so ±3 stays a small step.
- A sentence above the line says the same in words; it is the text alternative, so the
  SVGs are `aria-hidden`. With fewer than two rated matches there is only the sentence,
  without the note.
- Four sizes (240×170, 320×190, 480×210, 640×230 units, `RatingLineBuilder::SIZES`), each
  with 44 units on the left for the start label and 80 on the right for "now".
  The box shows the largest that fits and never enlarges it: 240 below a 300 px box, 320 from
  300, 480 from 440, 640 from 600 (container queries in px, only `>=` in ascending order,
  so a fractional box just under a threshold never shows two lines). So the 14-unit labels stay at
  about 13 to 14 px; the target is 12 to 16 px, checked by `tests/e2e/rating_line.spec.ts`
  on the home and team page from 320 to 1280 px. Below a 216 px box (a phone with a much
  larger text size) the smallest line shrinks further rather than overflow.
- The labels do not follow the user's text size, since their rooms are fixed units; the
  sentence and the note above the line do.
- Dots for the matches up to 25 of them, and only while a step is at least 8 units wide
  (`RatingLineViewData::MIN_DOT_STEP`); with a radius of 3 and their outline they never
  touch. A longer history is a plain line, like a price chart: 64 dots looked like a string
  of beads that hid the small losses. The tooltip works the same with or without dots.
- Forced colours use the system colours; in print the line is not split across pages.
- The geometry comes from `src/Service/RatingLineBuilder.php`; the template only draws,
  with attributes and classes (no inline style, CSP).

## Page links

- Below a list with more than one page: the line, then Previous, the page numbers and Next.
  Phones show the first, the current and the last page with "…" between, and Previous and Next
  as arrows (their words for screen readers; left out where they lead nowhere). From 48em the
  page on each side of the current one too, and the words beside the arrows. Each number is
  named "Page 5".
- The line names what it counts and says "to" in words: "Matches 201 to 250 of 517". A dash
  between two numbers is read as one number by screen readers ("120 of 64").
- Decisions: `design/daylight/README.md`, "Page links: numbers on phones, the line in words".

## Rating ledger pages

- The team page folds every match with its rating change under the rating line. Above 20
  matches a choice "Rows per page" (20, 50, 100; 100 by default) stands above the list,
  and page links of its own ("Pages of the rating changes") follow it when there are more
  matches than rows. Up to 20 matches there is neither.
- Only these three values count; any other value in the address gives 100, so a page never
  holds more than 100 rows. A page past the end answers "not found", as the match list does.
- A choice or a page link loads only the list; the page does not reload and the fold stays
  open. The choice stands outside the list it loads, so the focus stays on it; after a page
  link the focus goes to the list's caption, which brings its top into view. A visually
  hidden `role="status"` line says once, in words, what loaded ("Matches 21 to 40 of 64").
- While it loads the rows stay and a small spinner turns beside the choice, as at a sort
  heading (none with reduced motion). On a server error or without a connection the rows stay,
  the choice goes back, and an amber notice offers "Try again" (only by hand).
- Without JavaScript a "Show" button sends the choice. The address carries the choice and
  the page, so a shared link and Back show the same list, with the fold open.

## Record pie

- A team's record as a pie: won, drawn, and lost of its official matches between exactly
  two league teams, the matches that move the rating. It stands in the Statistics card of the team
  page and of the player page, there over the official matches of two sides with the player in the line-up
  (`templates/components/team_record.html.twig`); "Your team" on the home page shows the
  same numbers without it.
- The numbers stay the words. Each label gets a swatch as its legend, and each count gets
  its share on a line of its own under it ("54%"), so every item in a row has the same
  height. The SVG is `aria-hidden`. An empty outcome keeps its swatch and says "0%".
- Slices run won, drawn, lost, clockwise from 12 o'clock, with a thin line in the card
  colour between them. A single outcome is a whole circle without lines. No counted match:
  no pie and no zeros, one sentence ("No official two-team match yet.").
- Colours: won and lost are the rating gain and fall colours, drawn is a cool grey. No red,
  because red means delete, deactivate, or error only. Each theme sets
  `--outcome-won`, `--outcome-drawn`, and `--outcome-lost`. Each slice must reach 3:1
  against the card, and the three must stay apart for protan, deutan, and tritan colour
  vision deficiency.
- Layout: the pie stands above the numbers in a narrow box and beside them from a 22rem box
  (container query), 5.5rem across.
- Pointing at or tapping a slice or a number links them: the other slices fade, and the number
  gets an underline in its slice's colour. The pie draws in once when it scrolls into view;
  never with reduced motion. Without JavaScript the pie is complete
  (`assets/controllers/record_pie_controller.js`).
- The geometry comes from `TeamRecordViewData::slices()`; the template only draws it, with
  attributes (no inline style, CSP). Forced colours keep the slice colours; print keeps
  them too.

## Invitations

- Anyone may be invited, also a player on another team; accepting needs no team (see
  [domain/teams.md](../domain/teams.md)). "Invite to team" stands after "Send message" on the
  page of every active player who is not on the viewer's own team, as "Send message" is.
- The invited player answers on the inviting team's page: right under its head a notice,
  only for them, with its own heading "Invitation" (`id="invitation"`, the message links
  there): who invited and until when, Accept (tangerine) and Decline. An invitation ends to
  the minute, so it names day, time and zone, on one line. It is there on load,
  so no live region and no focus move. The buttons name the team ("Accept the invitation
  from Treutel-Olson"). Accept stacks over Decline on phones, 0.75rem apart.
- Accept and Decline each open a page that asks first, as deactivating a team does: what
  happens, the action, Cancel back to the team. Decline is not red: red means delete,
  deactivate, or error only.
- A player on a team gets no Accept, not even a disabled one. The notice says why and links
  the way out, naming the own team ("leave Leffler-Stark first"): a member leaves it; a
  captain hands the captaincy to another member first; the only member deletes it, or
  deactivates it once it has matches. Decline stays. A captain who may not take the way out gets the sentence without the link, plus
  "Ask an admin to make another member captain." or "Ask an admin to delete (deactivate)
  the team."
- An old link shows in the same place why the invitation is no longer open, without
  buttons, under the heading "Invitation ended": expired on a date, withdrawn by its sender,
  or declined. No status role: it is
  there on load, and the heading "Invitation" finds it.
- The overview "Team invitations" lists the invitations a player received: Team, Invited
  by, Sent, Expires, newest first, no buttons; each team leads to its notice. On phones
  Invited by, Sent and Expires leave below 48em for a muted line under the team ("invited by
  Løkke · expires 11 Oct"). Dates never wrap; names may. With none, the sentence "You have
  no pending team invitations." alone. It is reached from the account menu.
- Where a team sees its pending invitations, an invited player on another team has that team
  on a line of its own under the name ("on Leffler-Stark"), above "invited by …".
- After sending, the inviter is back on the player's page, where a status under the
  breadcrumb follows the invitation, which is made in the background. First a sky notice
  "Sending the invitation to blinkfast for Leffler-Stark…" ("This usually takes under a
  minute. This notice changes once it is sent."), with a spinner in the icon's place (the
  send icon with reduced motion, never both; in forced colours, as every spinner, a grey
  track with a dark arc); then the green "blinkfast was invited to Leffler-Stark"
  with the day and time it expires (when a teammate had invited them a moment earlier: "Mirabelle
  invited blinkfast earlier", no message link). The page checks by itself; after 2 minutes an amber "The invitation
  has not gone out yet" with "Check again", still checking every 30 seconds up to 15 minutes.
  A press says "Checking…" on the button at once, without the half second of a form's button:
  when nothing changed, no other sign follows. It stays until the answer is there, and for a
  second at least when nothing changed. A check the page makes by itself shows no word
  (`tests/e2e/player_invitation_notice.spec.ts`).
  A refusal is red, "The invitation could not be sent", with the reason (the team was
  deactivated, the player's account is no longer active, the inviter left the team or may no
  longer invite). Only a change is announced, politely, and "Checking…" after a press; the refusal as an alert, at once.
  "Invite to team" is hidden while any of these notices shows.
- Decisions and pages: `design/daylight/README.md`, "Invitations: anyone can be invited" and
  "Invitations: while the invitation is on its way".

## Wide tables

- A table's lines end 16 px before the edge of its card, 8 px in cards under 20rem. The
  shadow of a wide table still reaches the edge.
- In a row only the name it is about is bold; other links in it are not.
  A map has no page: where a row is about a map, its name leads to its matches.
- A name never widens a table. Team names and callsigns wrap inside their cell: a callsign
  at its own seams first, a word in the middle only where a piece does not fit. How many
  lines a name takes is free; no dots, and letters never stand one under the other. In the
  player list a callsign keeps room for about nine letters (9ch) where team and country
  have columns.
- Before a table scrolls, a date with a clock gives room: it stands on two lines, broken
  between its two parts (see "Dates day first"). The matches of a team or a player do so
  for both dates while the table has 43rem to 58rem, the widths of upright tablets and a
  little more; from 58rem the played date has its line. There the longest values fit beside
  it in Verdana too, the widest font of the themes (`tests/e2e/daylight_pages.spec.ts`; the
  two lines: the user, 2026-12-28). In the same range its cells have 8 px at the sides in
  every theme, as Daylight has everywhere: the 16 px of the other themes left no room for
  a year on the date in Verdana (the user, 2026-12-28).
- The server list keeps its row of phones (owner, address, last update and the buttons under
  the name) until its table has 59rem: its columns need that much. In columns the name keeps
  at least 8rem. An address has places to break before its dots, an address of numbers has
  none; an owner has the seams of a callsign. A hyphen in an address can break too, and under
  the name so can a part longer than its line. No sign is added, and a copied address is
  exact (the user, 2026-12-28).
- A table wider than its box scrolls sideways inside its frame, never up and down.
- While it is wider (by more than a pixel), the frame is a tab stop named by the table's
  caption (`role="region"`), so the arrow keys scroll it, also where rows have no links.
  A table that fits is no tab stop. Every table in a frame has a caption, a hidden one
  where the page heading already says what it shows.
- The frame takes the same focus ring as links and buttons: it says "this box scrolls,
  use the arrow keys". Keep it that ring; never a box-shadow (forced colours drop it).
- A soft shadow at a side shows there is more of the table hidden there, at the end when
  scrolled to the start, at both sides in between. Themes set its shade with
  `--table-edge-shadow` (stronger on dark tables). No transition with reduced motion.
- Why our own markup: browsers decide themselves whether Tab reaches a scroll box, and
  none names it; Safari does not reach it at all. Details and sources:
  `assets/controllers/scroll_region_controller.js`.

## Lazy parts

- Only the parts that differ per viewer load on their own, in a Turbo frame; the
  rest of the page is the same HTML for everybody.
- A part that stands above others keeps its room while it loads, on the frame too:
  "Loading…" goes a moment before the content is there.
- A part says only what the page knows (the user, 2026-11-27). No reason in a failed
  line: the page cannot tell no connection from a server out of reach, and nothing
  loads by itself later.
- States, from `assets/controllers/live_frame_controller.js`: "Loading…" only while
  the request runs (Turbo's `busy`); every failed load, an empty answer included, says
  "Could not load your team." (the part's own words) with "Try again". Quiet grey
  lines: no box, colour, or icon. The page head's buttons show nothing while they
  load, and "Loading…" only after "Try again".
- Screen readers: no live region on the first load. After "Try again" the focus goes
  to the part's heading, and a failed retry is said once in a status line outside
  the frame ("Still could not load your team."); a success says nothing. Each "Try
  again" is named for its part ("Try again: your team").
- Without JavaScript a note says what is missing ("This part needs JavaScript.") and,
  on the home page, links to the team page.
- The viewer's team in Latest results is marked in the browser after the frame loaded
  (`assets/controllers/your_team_controller.js`): a tangerine "Your team" label and a
  tangerine bar at the row's start ("you / here / act").

## Page changes

- After a link, Back, or a form that leads to another page, a visually hidden `role="status"`
  line says the page's title once, as a browser does for a page it loads itself
  (`tests/e2e/page_title_said.spec.ts`; the user, 2027-01-01).
- A page that puts the focus on its own message does not say the title too: the error summary of
  a refused form, the heading of search results.
- A list sorted or paged in place keeps its own line.

## Sort headings

- A sortable heading is a link; the sorted column has an arrow and `aria-sort`, and a
  second tap turns the order round. The line above the list names the order it shows.
- At a tap, the arrow, `aria-sort`, and the line change at once, and a small spinner
  sits beside the arrow; with reduced motion there is no spinner. The rows stay until
  the sorted list replaces them, and nothing else in the heading row moves.
- Two taps on the same heading within half a second count as one; the list always ends
  in the order of the last tap.
- Once the list is in, focus is back on the tapped heading, and a visually hidden
  `role="status"` line says the order once ("Sorted: most recently played first.").
- Without a connection or on a server error, the heading and the line go back to the
  order of the rows; nothing is shown or said, as there is no room for a button there.
  Mechanics: [infrastructure/frontend-stack.md](../infrastructure/frontend-stack.md#sortable-lists).

## Player search

- One field, "Callsign, team or BZID", with the choice "Show" (All, On a team, No team) and
  a secondary button "Search", on top of the player list, above "Online now". Both labels are
  visible. On phones the choice and the button share a line, at 320 px too.
- Folded behind one line, "Search players" with a chevron, in the page's link ink; open on a
  result page. The browser's own `details`, so it works without JavaScript and screen readers
  hear whether it is open. Every list's search folds alike (the user, 2026-12-15).
- It finds a part of the callsign or of the team's name, whatever the case and the accents,
  or a whole BZID; only then the row shows the BZID under the callsign.
- The result is a page with an address: a heading that says what was asked ("Players without
  a team matching “k”"), the number found, "Show all players", and the list in its own order.
  No introduction and no "Online now". The focus goes to the heading, without a ring.
- Nobody found: "No player matches “kreutz”", "Try fewer letters.", no empty table.
- Decisions and pages: `design/daylight/README.md`, "Players: the search".

## Match search

- Four fields on top of the match list, folded behind "Search matches": "Team", "Against
  (optional)", "Map" (Any map, each map played, by the alphabet), and "When" (Any time, Last
  12 months, each year with matches), with a secondary button "Search". On wide screens all
  stand on one line; on phones the teams and the map have lines of their own and When stands
  beside the button, below 24em on a line of its own. No known map, no field "Map".
- A part of a team's name, whatever the case and the accents. With Against, both teams took
  part, two different teams.
- The result is a page with an address: a heading that says what was asked, the number found
  ("newest first"), "Show all matches", the list. A year links its months; a month from an
  address, or a season from its page, is offered in When. All are UTC.
- The map stands in the heading without quotation marks, as it is chosen, not typed:
  "Matches of teams matching “kreutz” on hix in Fall 2026".
- Nobody found: "No matches of teams matching “kreutz”", "Try fewer letters." ("Try fewer
  letters or any map." with both), no empty table.
- Decisions and pages: `design/daylight/README.md`, "Matches: the search".

## Bans

- "Ban player" is a red button on its own page, below "What happens": the line-up, the team,
  the message, what is public. Reason first, then "How long" as radios, one under the other
  (1 week, 2 weeks, 1 month, 3 months, No end, Until a date); "Last day" stands inside that
  group, as it belongs to "Until a date". "Lift ban" is a main action, not red: it undoes.
- Before the button one sentence says when the ban will end, for the chosen length, in the
  viewer's zone: "The ban ends Wed, 6 Jan 2027, 19:08 UTC+1." or "The ban has no end."
  Nothing stands there without a length or a valid day (the user, 2026-12-23).
- The player page shows a running ban to everyone in an amber notice above the card: name,
  end in the viewer's zone (with the offset of the end day), reason, "Banned by the League
  Council." The player alone also reads "You can answer the message about your ban."
- Admins see "Bans" below the admin comments: the history with the names, "Ban player"
  while none runs, "Lift ban" at the running one.
- Two links lead to `/bans`: "Bans" below the list of players, as "Deactivated teams" on the
  team list, and "All bans" in the amber notice. None in the menu or the footer (the user,
  2026-12-23).
- `/bans` reads like the news. Each ban carries its state in words, as a tag: "Running"
  (amber), "Lifted early", "Ended". Colour is never the only sign.
- Pages: `player-ban*`, `player-banned*`, `bans*`. Decisions: `design/daylight/README.md`, "The ban pages".

## A button while its form is on its way

- The pressed button is locked at once, so a second press sends nothing. It stays
  focusable (`aria-disabled`, never `disabled`) and keeps its colour; it does not react to
  hover. While any form on the page is on its way, no other form there can be sent.
- After half a second the button says what is happening, for everyone: "Deleting…",
  "Saving…", "Sending…". A small spinner in the button's text colour stands before the
  word only when motion is allowed. A faster answer shows no word at all.
- The label and the busy word share one cell, so the button always has the width of the
  longer text and never jumps; "Send" is as wide as "Sending…".
- Screen readers: the button keeps its name (the label), and a polite status line under
  the buttons says the busy word once, together with the visible word.
- Turbo's progress bar is hidden while a form is on its way; link visits keep it.
- After 8 seconds a muted line under the buttons says "Still waiting for the website’s
  answer…" (status, no symbol). With no answer after 30 seconds, or when the request
  fails, the button is free again with its label, and an alert line with the amber
  warning symbol (in other themes their own amber, a light one on a dark theme) says
  "No answer from the website. It may still have worked, so check before you try
  again." No reason: the page cannot tell no connection from a website out of reach
  (see "Lazy parts"). Forms with fields add "Everything you entered is still here."
  A search stores nothing and can safely be sent again, so it says only "No answer from
  the website. Try again." (`tests/Twig/SubmitButtonTemplateTest.php`).
- Both lines are in the page from the start and empty, so screen readers hear what is
  written into them; empty, they take no room. The focus stays on the button. Cancel
  stays a link; it leaves the page and does not stop what was sent.
- Without JavaScript the form is sent as before; the website keeps a form sent twice
  from being stored twice.

## Related

- Theme mechanics and hooks: [patterns/add-scss-theme.md](../patterns/add-scss-theme.md)
- Template conventions (breadcrumb, page actions): [patterns/add-twig-template.md](../patterns/add-twig-template.md)
