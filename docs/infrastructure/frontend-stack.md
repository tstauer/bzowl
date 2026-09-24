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

Media queries go through the named mixins in
`assets/styles/utilities/_breakpoints.scss` -- never write a raw viewport width.
The module mirrors the CSS custom media queries proposal (`@custom-media`,
Media Queries Level 5): each mixin is the named media state a future native
alias would be, so the later switch to `@media (--md)` is mechanical.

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

- Steps `sm` (640), `md` (768), `lg` (1024), `xl` (1280) pair with the
  `--container-*` widths. `md` means iPad portrait (exactly 768px) gets the
  desktop layout -- the full row nav, not the burger. (`var()` is invalid inside
  `@media`, so container widths cannot double as breakpoints.)
- `tables-classic` (641) gates the responsive-table family: rows stack into
  cards up to and including 640px. `table-row-hover` additionally requires
  `(hover: hover)`.
- `match-summary-wide` (900) is page-tuned (match detail page only); prefer
  reusing a step over adding new page-tuned states.
- `below-md` is only for mobile-only *polish* (e.g. a theme's burger-panel
  styling) -- never for layout structure.
- `hover-capable` gates tint/lift hovers behind `(hover: hover)`: tap-triggered
  hover sticks on touch, so interactive tints (buttons, nav items, cards,
  messages) live inside it, paired with an `:active` rule for touch press
  feedback. Link underline/color hovers stay ungated.
- Only mixin names are API; the values live in the module definitions.
- The mixins emit media range syntax (`width >= 768px`), Baseline in all major
  browsers since March 2023.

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

## Turbo (Hotwired)

- Bundle: `symfony/ux-turbo` 2.32+
- Config: `config/packages/ux_turbo.yaml`
- Provides SPA-like page transitions without writing client-side routing

Turbo Drive intercepts link clicks and form submissions, swapping the `<body>` via
fetch. Turbo Frames and Turbo Streams are available for partial page updates.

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
