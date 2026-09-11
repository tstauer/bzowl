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
| `utilities/`  | Mixins, helpers                       |

Partials follow the underscore-prefix convention (`_dark.scss`) and are imported from
`app.scss`.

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
