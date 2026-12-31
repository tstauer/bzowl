# Add an SCSS Theme

## When to use

Use this pattern when adding a new visual theme to the application. The project supports
multiple themes selectable by users via a theme switcher. Each theme is a set of SCSS
variable overrides applied through a `[data-theme]` attribute on the root element.

## Files to create/modify

- `src/Enum/ThemeEnum.php` -- add new enum case
- `assets/styles/themes/_xxx.scss` -- new theme SCSS partial
- `assets/styles/themes/_all.scss` -- import the new partial
- `templates/components/theme_switcher.html.twig` -- update if custom label needed
- `tests/e2e/tools/theme-shots.mjs` -- add the theme to the hardcoded `themes` list

## Step-by-step

### 1. Add a case to `ThemeEnum`

Edit `src/Enum/ThemeEnum.php` and add a new case:

```php
enum ThemeEnum: string
{
    case DARK = 'dark';
    case SNOW = 'snow';
    // ... existing cases
    case MY_THEME = 'my-theme';  // <-- add here
}
```

The string value becomes the `data-theme` attribute value and the cookie value.

`ThemeEnum::getDefault()` names the theme a visitor gets before choosing one. Leave it
alone unless the new theme should become the default; `tests/Application/LayoutThemeTest.php`
names the default too and changes with it.

### 2. Create the SCSS theme file

Create `assets/styles/themes/_my-theme.scss`. Follow the pattern of existing theme files:

```scss
[data-theme="my-theme"] {
    --color-bg: #ffffff;
    --color-text: #333333;
    --color-primary: #0066cc;
    --color-secondary: #444444;
    --color-accent: #ff6600;
    // Override all CSS custom properties used in base/ and components/
}
```

`--flag-border-color` is the hairline around country flags. Its default is mixed from
the text colour and suits most light themes; set it when the theme's surfaces need a
stronger line (a dark theme needs a light one). Add the theme to the list in
`tests/e2e/country_flag.spec.ts`, which checks the line against the surface.

`--nav-border-color` is the line under the header and above the footer. Its default is
mixed from `--color-on-background`; leave it unset unless the theme wants a line of its
own character (6x7) or none (Daylight's header). `tests/e2e/theme_contrast.spec.ts`
("the lines under the header") measures it as painted.

A dark theme with dark fields sets `color-scheme: dark`, so that the browser draws its own
symbols light, such as the calendar of a date, and names a lighter arrow for the selects
(`_dark.scss`). 42 and 6x7 have light fields and leave it. The tests "the calendar symbol of
a date shows" and "a field shows its frame and its arrow" in
`tests/e2e/theme_contrast.spec.ts` measure both.

`--focus-color` is the line around the link, button or field the keyboard has reached
(`assets/styles/base/_focus.scss`). It needs 3:1 on the page and on a card and must not look
like the red of an error (`--input-error-border-color`), also with a red-green deficiency.
Unset, it is Skyblue's blue; a theme with an orange, brown or red accent takes
`var(--color-on-background)`.
A theme with light cards on a dark page also sets `--focus-on-surface-color`. A new light
surface goes into the list in `_focus.scss`. Add the theme to `focusColours` in
`tests/e2e/theme_contrast.spec.ts` ("whatever the keyboard reaches").

Form fields: `--input-border-color` is mixed from the field's own text colour and reaches
3:1 by itself; set it only for a tint of the theme.
`--input-placeholder-color`, the example in an empty field, is mixed from the text's colour
too; a tint of its own needs 4.5:1 and stays clearly weaker than typed text.
`tests/e2e/theme_contrast.spec.ts` measures them ("a field shows its frame and its arrow",
"the field in use has a line around it that is not like an error", "the example in an empty
field can be read and does not look typed").

### 3. Import the theme in `_all.scss`

Edit `assets/styles/themes/_all.scss` to include the new partial:

```scss
@use 'dark';
@use 'snow';
// ... existing imports
@use 'my-theme';
```

### 4. Verify the theme switcher picks it up

The theme switcher at `templates/components/theme_switcher.html.twig` uses
`theme_choices()` from `ThemeExtension`, which calls `ThemeEnum::cases()`. Adding a new
enum case automatically includes it in the switcher -- no template change needed unless
a custom display label is required.

The `theme_controller.js` Stimulus controller handles:
- Setting the `data-theme` attribute on `<html>` for instant visual switch.
- Persisting the choice in a cookie (read by Varnish/CDN via `X-Theme` header).

### SCSS directory structure reference

```
assets/styles/
  app.scss              -- main entry, imports all partials
  base/                 -- typography, variables, reset
  components/           -- buttons, cards, forms, tables, messages, navigation
  pages/                -- page-specific styles
  themes/               -- theme overrides (one partial per theme)
  utilities/            -- layout helpers
```

## Verify

```bash
make install && make run-tests
```

`make install` is required after *any* SCSS change, not just new themes: the Docker
app serves prod-compiled assets, and the composer scripts triggered by `make install`
re-run `sass:build` and `asset-map:compile`. Without it, the site keeps serving the
stale compiled stylesheet and your changes appear to have no effect.

## Optional layout hooks

`templates/base.html.twig` renders a few elements that are hidden by default
(`assets/styles/components/_navigation.scss`) and can be revealed by a theme.
`daylight` (`assets/styles/themes/_daylight.scss`) is the reference:

| Hook | Content |
|------|---------|
| `.site-header__login`, `.site-header__inbox` | Header call to action: login button (logged out) or inbox link |
| `.nav__icon` | Lucide icon per nav entry (`menu_item(label, route, permission, active_routes, icon, primary)`) |
| `.nav__item--primary` | Entries a compact navigation keeps visible (daylight's tab bar) |
| `.nav__toggle-label` | Visible "Menu" label on the toggle; stays part of its accessible name |

When a theme duplicates an element through these hooks (e.g. the login link),
only one copy may be visible at a time — hide the other with `display: none`,
which also removes it from the accessibility tree.

The brand (`.site-brand`: the owl mark and the `common.label.site_name` wordmark)
is not a hook: every theme shows it, because it is the way home and the navigation
has no "Home" entry. A theme may restyle it but must keep it visible.

The account menu (`.account__user` and `#account-menu`,
`templates/components/account_menu.html.twig`, base style in
`assets/styles/components/_account-menu.scss`) is not a hook either: signed in, every
theme shows the avatar at the end of the header. It opens who is signed in, My profile,
My team (only on an active team), Team invitations (always) and Log out. A theme may
restyle it.

## Optional rating colours

A rating change always shows its sign ("+14", "−14", "±0"), so no theme needs colours
for it. A theme may add them with two tokens (`assets/styles/components/_rating-cell.scss`):

| Token | Colours |
|-------|---------|
| `--rating-up-color` | The change of a rating gain |
| `--rating-down-color` | The change of a rating fall |

- Set both or neither.
- Both need 4.5:1 on `--table-bg` and on `--table-row-hover-bg`: the match list tints the
  row under the pointer. `tests/e2e/theme_contrast.spec.ts` checks it.
- Check the pair for red-green colour vision deficiency, and keep red for errors and delete.

Without the tokens the change is muted on the match page and takes the text colour in the
match list. `daylight` is the reference; it also makes the change bold and adds an arrow
icon through the `rating-cell--up` and `rating-cell--down` classes.

## Record pie colours

The record pie (`assets/styles/components/_record-pie.scss`) takes three tokens:

| Token | Colours |
|-------|---------|
| `--outcome-won` | The won slice and its swatch |
| `--outcome-drawn` | The drawn slice and its swatch |
| `--outcome-lost` | The lost slice and its swatch |

- `skyblue` sets the default for every theme (green, cool grey, fuchsia). A theme sets
  all three or none.
- Each needs 3:1 on the card. The three must stay apart for protan, deutan, and tritan
  colour vision deficiency; a warm grey for drawn looks like the green to deuteranopia.
  No red: red means delete, deactivate, or error only.
- `tests/e2e/theme_contrast.spec.ts` pins every theme's three colours and checks 3:1 on
  the card. Add a new theme to its `outcomeColours` list.

## Wide table edge shadow

A table wider than its box shows a shadow at the side where more is hidden
(`assets/styles/components/_tables.scss`). Its shade is `--table-edge-shadow`,
default `rgb(0 0 0 / 0.16)`. A theme with a dark table sets it stronger (`dark`: 0.5),
or the shadow disappears.

## Checklist

- [ ] New case added to `ThemeEnum` with a kebab-case string value
- [ ] SCSS file created in `assets/styles/themes/` with `_` prefix
- [ ] New partial imported in `assets/styles/themes/_all.scss`
- [ ] Theme added to the `themes` list in `tests/e2e/tools/theme-shots.mjs` (`make theme-shots`)
- [ ] Theme overrides all CSS custom properties used across the app
- [ ] Theme appears in the theme switcher dropdown
- [ ] Text contrast is readable for normal, hover, focus, disabled, and error states
- [ ] `--table-row-hover-bg` differs visibly from `--table-stripe-bg` (classic layout only; hover additionally requires `(hover: hover)` — see `assets/styles/components/_tables.scss`)
- [ ] `--link-hover-color` keeps 4.5:1 on `--table-row-hover-bg`: links in a tinted row of the match list take it
- [ ] `--rating-up-color` and `--rating-down-color`: both set or neither (see "Optional rating colours")
- [ ] `--outcome-won`, `--outcome-drawn`, `--outcome-lost`: all three or none, and the theme in `outcomeColours` in `tests/e2e/theme_contrast.spec.ts` (see "Record pie colours")
- [ ] Theme added to the `themes` list in `tests/e2e/country_flag.spec.ts`; `--flag-border-color` set if the default hairline is too faint on the theme's surfaces
- [ ] Media queries use the mixins from `assets/styles/utilities/_breakpoints.scss` (`below-md` for mobile-only theme polish) -- no raw viewport widths
- [ ] Focus outlines remain visible for keyboard navigation
- [ ] Verified the theme renders correctly on key pages (home, team, match) on desktop and mobile (`make theme-shots` captures both tiers)
- [ ] Added or updated Playwright coverage if theme switching behavior changes

## See also

- [docs/patterns/add-stimulus-controller.md](add-stimulus-controller.md)
- [docs/architecture/tech-stack.md](../architecture/tech-stack.md)
- [docs/patterns/add-twig-template.md](add-twig-template.md)
