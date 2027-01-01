# Frontend Stack

BZOWL uses Symfony AssetMapper -- there is no Webpack, Vite, or Node.js build step for
production assets. Node/npm is only present in the Playwright container for E2E tests.

## Asset Mapper

- Config: `config/packages/asset_mapper.yaml`
- Import map: `importmap.php`
- Entry point: `assets/app.js`
- Composer auto-scripts run `importmap:install` and `asset-map:compile` on install

AssetMapper resolves ES module imports at deploy time and writes a JSON import map into
the HTML `<head>`. No bundler is involved.

## Country flags

Flags come from the `lipis/flag-icons` Composer package (the same release as the npm
package `flag-icons`, without npm). `asset_mapper.yaml` maps its
`flags/4x3/` folder to `flags/`, so Denmark is `flags/dk.svg`. The Twig function
`country_flag_url(user.country)` in `src/Twig/Extension/CountryExtension.php` returns
its URL, or null for no country. To update the flags, run `composer update lipis/flag-icons`.

Render a flag as `<img class="country-flag">`. The class
(`assets/styles/components/_images.scss`) draws a hairline around the flag in
`--flag-border-color`. Many flags carry the colour of the surface they sit on (Estonia's
or Japan's white on a white row) and would bleed into it otherwise. The default in
`assets/styles/base/_variables.scss` is mixed from the surrounding text colour; a theme
sets its own colour where that is too faint (`dark` does).
`tests/e2e/country_flag.spec.ts` checks in every theme that the hairline stands out
from the surface.

## SCSS

Provided by `symfonycasts/sass-bundle`.

- Main file: `assets/styles/app.scss`
- Config: `config/packages/symfonycasts_sass.yaml`

After any SCSS change, run `make install`. Its `composer install` runs the
`auto-scripts` in `composer.json` (`cache:clear`, `assets:install`,
`importmap:install`, `asset-map:compile`), which recompiles the SCSS **and** clears
the cache. Running `./bin/console sass:build` alone compiles but may still serve
stale CSS from cache.

Directory layout inside `assets/styles/`:

| Folder        | Contents                              |
|---------------|---------------------------------------|
| `base/`       | Resets, typography, variables         |
| `components/` | Buttons, cards, forms                 |
| `pages/`      | Page-specific overrides               |
| `themes/`     | Theme files (e.g. `_dark.scss`)       |
| `utilities/`  | Mixins, helpers, breakpoint tokens    |

Partials follow the underscore-prefix convention (`_dark.scss`) and are imported from
`app.scss`.

### Breakpoints

Viewport media queries go through the named mixins in
`assets/styles/utilities/_breakpoints.scss` -- never write a raw viewport
width outside that module. The module mirrors the CSS custom media queries
proposal (`@custom-media`, Media Queries Level 5): each mixin is the named
media state a future native alias would be, so the later switch to
`@media (--md)` is mechanical.

```scss
@use "../utilities/_breakpoints.scss" as bp;

.team-profile-layout {
    // Base styles describe the smallest viewport (mobile-first)...
    display: grid;

    // ...larger viewports layer on via the named states.
    @include bp.md {
        grid-template-columns: 300px 1fr;
    }
}
```

- Steps `sm` (640), `md` (768), `lg` (1024), `xl` (1280). `md` means iPad
  portrait (exactly 768px) gets the desktop layout -- the full row nav, not the
  burger. The page container has no steps: it takes the whole width up to
  `--container-xl`, and only its gutters grow at `md`.
- Theme exception: `daylight` keeps its bottom tab bar up to `lg`, because its
  header row (wordmark, icons, six entries, user) does not fit below `lg`; tablets get
  the tab bar instead of a wrapped header (`assets/styles/themes/_daylight.scss`).
- `below-md` is only for mobile-only *polish* (e.g. a theme's burger-panel
  styling) -- never for layout structure.
- `hover-capable` gates tint/lift hovers behind `(hover: hover)`: tap-triggered
  hover sticks on touch, so interactive tints (buttons, nav items, cards,
  messages) live inside it, paired with an `:active` rule for touch press
  feedback. Link underline/color hovers stay ungated.
- Only mixin names are API; the values live in the module definitions.
- The mixins emit media range syntax (`width >= 768px`), Baseline in all major
  browsers since March 2023.

### Container queries

**Component-space** questions ("how much room does this component have?") do
not use the breakpoint mixins -- they use container queries against the
layout region the component sits in. Three elements carry `container-type:
inline-size` and mark that region:

| Element          | Measured by its content                                      |
|------------------|---------------------------------------------------------------|
| `main`           | page-level content (table-wrapper chrome, match summary grid)  |
| `.card`          | card content (match results table, match summary)             |
| `.table-wrapper` | tables in wrappers (team/user/match/server lists)             |

- Queries are unnamed (`@container (width >= 37.5rem)`) and match the
  **nearest** enclosing container, so a component always measures the box it
  actually sits in -- correct in sidebars and cards, where a viewport query
  guesses wrong.
- Thresholds are component-owned and in `rem` (they scale with the user's
  font size): `37.5rem` (600px) = classic table layout, `53rem` (848px) =
  the match page's head in one line, `56rem` (896px) = six columns in the match
  page's results table. They replaced the old 641px/900px viewport
  proxies.
- Do not add further `container-type` declarations inside cards or table
  wrappers: a nested container would steal the queries of the content within.
- Canonical example: `assets/styles/components/_tables.scss` -- on phones a
  table keeps its rows, and columns that do not fit stand under the row's name
  (`.col-wide`, `.row-meta`); columns, stripes and row hover are added when the
  table's own box is wide enough.

## Stimulus (JavaScript)

- Bundle: `symfony/stimulus-bundle` 2.32+
- Runtime: `@hotwired/stimulus` 3.2.2
- Controllers directory: `assets/controllers/`
- Registry: `assets/controllers.json`

Notable controllers:

| Controller                      | Purpose                            |
|---------------------------------|------------------------------------|
| `theme_controller.js`           | Dark/light theme toggle            |
| `nav_controller.js`             | Mobile burger menu toggle          |
| `collection_controller.js`      | Dynamic form collection management |
| `csrf_protection_controller.js` | CSRF token injection               |
| `when_controller.js`            | Shows a UTC `<time>` in the viewer's zone, UTC in a tooltip |
| `timezone_controller.js`        | Names the viewer's zone in the footer |
| `inbox_count_controller.js`     | The unread count at the envelope in the header ([below](#the-unread-count)) |
| `sortable_list_controller.js`   | Sort headings of a list in a Turbo frame: shows the new order at the tap ([below](#sortable-lists)) |

Shared modules that are not controllers live in `assets/lib/` and are imported by
relative path (e.g. `assets/lib/local_time.js`). Listeners for the whole page that
belong to no element (`assets/lazy_parts.js`, `assets/page_title.js`, `assets/picker.js`,
`assets/player_change.js`, `assets/submitting.js`) sit next to `assets/app.js`, which imports them. Dates and times are covered in
[patterns/add-twig-template.md](../patterns/add-twig-template.md#dates-and-times).

## Autocomplete (pickers)

- Bundle: `symfony/ux-autocomplete` (Tom Select from the import map), controller
  loaded lazily (`assets/controllers.json`)
- Tom Select's own stylesheets are **not** imported; the complete look is
  `assets/styles/components/_picker.scss`, tuned per theme through `--picker-*`
  variables
- `assets/picker.js` renders chips and suggestions (avatar or team icon, name, meta
  line), labels the remove buttons, and announces changes to screen readers. It hooks
  into the `autocomplete:pre-connect` and `autocomplete:connect` events of every
  field with `data-picker`.
- Fields: `src/Form/Type/RecipientAutocompleteType.php` (message "To": players and
  teams, endpoint `/autocomplete/recipient` from `src/Form/Autocomplete/RecipientAutocompleter.php`),
  `src/Form/Type/PlayerAutocompleteType.php` (match participants, endpoint
  `/autocomplete/player?team=<id>` from `src/Form/Autocomplete/PlayerAutocompleter.php`;
  `assets/picker.js` follows the side's team field);
  routes in `config/routes/ux_autocomplete.yaml`
- Design rules: [design/daylight.md](../design/daylight.md#pickers)

## Turbo (Hotwired)

- Bundle: `symfony/ux-turbo` 2.32+
- Config: `config/packages/ux_turbo.yaml`
- Provides SPA-like page transitions without writing client-side routing

Turbo Drive intercepts link clicks and form submissions, swapping the `<body>` via
fetch. Turbo Frames and Turbo Streams are available for partial page updates.

### One press, one request

`assets/submitting.js` keeps a pressed submit button locked until the answer is on
screen, and lets it say what is happening meanwhile (Daylight rule
[A button while its form is on its way](../design/daylight.md#a-button-while-its-form-is-on-its-way)).
Turbo disables the button while the request runs, but enables it again when the
answer's headers arrive, before the page is read and shown. A press in that moment sent
the form a second time, and Turbo dropped the first answer.

- Every submit button is written with `templates/components/submit_button.html.twig`
  (`with_context = false`: `label`, `busy` from `common.busy.*`, `variant`, `class`,
  `aria_label`, `fields`, `search`). It renders the label and the busy word in one cell, and the
  two empty lines after the button (`.send-lines`: a status and an alert) with their
  texts from `common.submit.*` in `data-*` attributes. `tests/Twig/SubmitButtonTemplateTest.php`
  fails on any other submit button, a `SubmitType` or `form(form)` in a template.
- The lock is `aria-disabled`, never `disabled`: a disabled button loses the focus.
  `turbo:submit-start` takes away the `disabled` Turbo has just set and gives the focus
  back when Chromium already moved it. A submit listener on `window` in the capture
  phase cancels every further submit on the page while a form is on its way, before
  Turbo's own listener sees it: a press, Enter in a field, `requestSubmit()`, another
  form (Decline beside Accept). A second submission would abort the first one.
- Timers from the press: after 0.5 seconds `data-busy` shows the busy word and the status
  line says it once (visually hidden); after 8 seconds the status line says the website
  is still being waited for; after 30 seconds the button is free and the alert line says
  that no answer came. A request that never gets headers is covered too.
- `turbo:submit-end` keeps the lock after any answer Turbo may show: the next page, a
  refused form (HTTP 422), or an error page after the redirect (the form may have gone
  through). With `detail.error` (no connection, or it broke) the button is free at once
  and the alert line says so; without an answer and without an error (cancelled, or a
  200 without a redirect, which Turbo refuses itself) the button is free and nothing is
  said.
- The alert line scrolls into view: it warns against pressing again, and stood below the
  screen's edge or behind the tab bar. So does the summary of a refused form, which Turbo
  focuses before it scrolls to the top (`tests/e2e/busy_button.spec.ts`,
  `tests/e2e/form_refused.spec.ts`). The copy Turbo keeps of that page loses the mark, so
  Back and the next empty form stay where they are.
- The failure line's warning symbol is amber in every theme: `#8a5a00` by default, a
  theme's own amber or a light one on a dark theme through `--send-line-icon-color`
  (cream, dark); `tests/e2e/theme_contrast.spec.ts` checks colour and 3:1 per theme.
- `html[data-submitting]` hides Turbo's progress bar while a form is on its way, also on
  the visit after the redirect; link visits keep it.
- `turbo:render` frees every locked button. Every page Turbo shows fires it, also a
  refused form or an error page, which are shown without a visit and get no
  `turbo:load`.
- `turbo:before-cache` and a `pageshow` from the back-forward cache free them and empty
  every line: a cached copy of the page must never come back locked or with an old line.
- Every form inside a frame targets the whole page (`target="_top"`). A form that
  renders into a frame would keep its button locked for the full 30 seconds; it needs
  a release on `turbo:frame-load` first. So would a form answered with a Turbo Stream
  (none is today); it needs a release on `turbo:before-stream-render`.
- Do not use `data-turbo-submits-with`: Turbo puts the old button text back when the
  answer arrives, before the page is shown.
- Tests: `tests/e2e/submitting.spec.ts` (the lock) and `tests/e2e/busy_button.spec.ts`
  (word, width, focus, lines, progress bar, the page-wide lock; Chromium, Firefox and
  WebKit) hold the request with `page.route`, drive the timers with `page.clock`, and
  pause the next page with `turbo:before-render` to look at the button in between.

### Lazy frames with states

A part of a page that differs per viewer (the home page's "Your team") loads in a
frame of its own, so the page itself stays the same for everybody:

- The page renders `<turbo-frame id="…" src="…" target="_top">` inside an element with
  `data-controller="live-frame"`; with `loading="lazy"` where nothing else on the page
  waits for it. Inside the frame: a loading note with
  `hidden` and `data-live-frame-target="loading"` (shown by the controller, so a browser
  without JavaScript never sees it) and a `<noscript>` note with a link to a full page.
- Beside the frame: two `<template>`s, `data-live-frame-target="error"` and `"offline"`,
  each with a button `data-action="live-frame#retry"`.
- The fragment route answers the same `<turbo-frame id="…">`; links inside open full pages
  (`target="_top"`). It sets `Cache-Control: private`.
- `assets/controllers/live_frame_controller.js`: an answer without the frame (server error,
  login page) fires `turbo:frame-missing`; the controller cancels Turbo's full-page visit
  and shows the error template. A network failure (`turbo:fetch-request-error`) shows the
  offline template. "Try again" loads the frame again, eagerly.
- A notice few viewers ever get (after a deletion, a removal, or with an invitation) stands in a
  frame with `data-notice-frame`: when its request fails, `assets/lazy_parts.js` leaves it empty
  instead of Turbo's "Content missing" (`tests/e2e/rare_states.spec.ts`).
- `assets/lazy_parts.js` sends each load of such a frame with fetch's `cache: 'no-store'`:
  without a connection Firefox answers from its own store, and the old part would count as
  a new one. `assets/app.js` imports it first, so it listens before Turbo starts the first
  load of a frame that is not lazy. With `no-store` the browser adds
  `Cache-Control: no-cache` to the request. A shared cache in front of the app must not
  follow that header from browsers, or it never answers these loads itself; most do not by
  default. Only "Online now" is the same for every viewer and could come from such a cache.
- Example: `templates/pages/home.html.twig`, `src/Controller/HomeController.php`; tests in
  `tests/e2e/home.spec.ts` (`page.route` fulfils 500 or aborts the request).

### Sortable lists

A list with sort headings reloads in a Turbo frame; without JavaScript the headings are
plain links that load the sorted page. `assets/controllers/sortable_list_controller.js`
makes a tap show at once (Daylight: "Match list: while it sorts"):

- At the tap, the tapped heading takes `aria-sort` and the arrow, the line above the
  list names the new order, and a `.spinner` (`assets/styles/components/_spinner.scss`)
  sits beside the arrow; with reduced motion the spinner is not shown. Turbo follows the
  link and keeps the rows until the sorted list arrives, and moves the address along
  (`data-turbo-action="advance"`), so Back returns to the earlier order.
- Two taps on the same heading within half a second count as one. A slower second tap
  turns the order round; Turbo cancels the earlier request. An earlier list that arrives
  anyway is not put in: the rows, the headings, and the focus stay until the last tap's
  list arrives.
- Once the list is in, focus goes back to the tapped heading and a visually hidden
  `role="status"` line outside the frame names the order once.
- After a page link the focus goes to the list's caption and the same line says "Matches 11 to 20
  of 110", on the match lists of a team and of a player (`tests/e2e/team_sort.spec.ts`). The
  focus brings the start of the list into view. Page links of the player list load the page.
- Without a connection, on a server error (the page stays), and on a page restored from
  Turbo's cache, the headings and the line go back to the order the rows are in.

The server gives the controller a map with one entry per order: its URL, the column and
`aria-sort` of its heading, the arrow, the line, the announcement, and the order a tap on
each column asks for next. So the toggle rule stays in PHP and the words in the
translations. `templates/components/sort_headings.html.twig` renders the headings, the map,
and the status line from an enum of orders (`toggle()`, `lead()`, `announcement()`):
`App\Enum\TeamMatchSortEnum` for match lists, `App\Enum\PlayerSortEnum` for the player
list. The line that names the order stays in the page template. Examples: the match list in
`templates/pages/team/show.html.twig` and the players in `templates/pages/user/list.html.twig`;
tests in `tests/Application/TeamMatchSortPageTest.php`, `tests/e2e/team_sort.spec.ts`, and
`tests/e2e/player_sort.spec.ts`.

### The unread count

The envelope in the header is the same HTML for every signed-in player; the browser adds the
number (rules: [design/daylight.md](../design/daylight.md#mobile)).

- `assets/lib/unread_count.js` keeps one count in the tab's session storage, with its player
  and the server's time. It gives the count only to that player and for 20 minutes; keep that
  below `session.gc_maxlifetime` (PHP's default: 24 minutes), so the number does not outlive
  the login. The count the server made last wins.
- `assets/controllers/inbox_count_controller.js` shows it in `connect()`. Stimulus calls that
  after Turbo has put the page in place and before the browser paints it, so nothing flashes.
  Work that waits for anything (a fetch, a timer) would come a frame too late.
- The message pages bring the count along in `data-inbox-count-known-value`.

### The title after a page change

Turbo swaps the body without a word to screen readers. `assets/page_title.js` writes the title
into the line `[data-page-title]` of `base.html.twig`, 200 ms after the page is in place, so the
line is known before it changes (Daylight rule [Page changes](../design/daylight.md#page-changes)).
It leaves out copies from Turbo's memory (the page itself follows), lists that load in a frame
(the same body stays), and pages with an `autofocus`.

### When the signed-in player changes

Turbo keeps the last pages in memory and shows them on Back. `assets/player_change.js` drops
them, and the remembered count, as soon as a page shows another player or none (a logout, a
login that ended, somebody else's login in another tab). It compares `data-viewer-id` of the
account in the header. Anything else a script remembers about the player must be deleted there
too.

## Icons

- Bundle: `symfony/ux-icons` 2.32+
- Icon set: Lucide (mail, log-in, send, and others)
- Config: `config/packages/ux_icons.yaml`

Use the `ux_icon()` Twig function or `<twig:UX:Icon>` component to render icons inline.

## Adding a New JS Controller

1. Create `assets/controllers/my_feature_controller.js`
2. Export a default Stimulus `Controller` subclass
3. Attach to HTML with `data-controller="my-feature"`
4. The controller is auto-discovered -- no manual registration needed

## See also

- [Docker and Environment](docker-and-environment.md) -- running the asset pipeline in Docker
- [Testing Guide](testing-guide.md) -- Playwright E2E tests for frontend behavior
