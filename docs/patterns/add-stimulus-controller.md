# Add a Stimulus Controller

## When to use

Use a Stimulus controller when a page needs client-side interactivity (toggling UI,
handling events, updating the DOM). Stimulus is the project's only JavaScript framework.
Do not add standalone scripts or inline JS -- CSP blocks them.

## Files to create/modify

- `assets/controllers/xxx_controller.js` -- new Stimulus controller
- `templates/pages/{domain}/yyy.html.twig` -- template that uses the controller

Note: `assets/controllers.json` is for third-party Stimulus controllers (e.g.,
`@symfony/ux-turbo`). Local controllers in `assets/controllers/` are auto-discovered
by Asset Mapper -- no registration step needed.

## Step-by-step

### 1. Create the controller file

Create `assets/controllers/xxx_controller.js` following the naming convention
(`snake_case` + `_controller.js`):

```js
import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['output'];
    static values = { url: String };

    connect() {
        // Called when the controller is connected to the DOM
    }

    doSomething(event) {
        event.preventDefault();
        this.outputTarget.textContent = 'Updated';
    }
}
```

Key conventions from the existing `theme_controller.js`:
- Import `Controller` from `@hotwired/stimulus`.
- Use the `/* stimulusFetch: 'lazy' */` comment to lazy-load when appropriate.
- Export a default class extending `Controller`.
- Define `targets`, `values`, and `classes` as static properties.

### 2. Connect the controller in a Twig template

Use `data-controller` to attach the controller to a DOM element:

```twig
<div data-controller="xxx">
    <button data-action="click->xxx#doSomething">
        {{ 'xxx.button.label'|trans }}
    </button>
    <span data-xxx-target="output"></span>
</div>
```

Naming rules:
- `data-controller="xxx"` matches `xxx_controller.js` (underscores become hyphens for
  multi-word names: `my_feature_controller.js` -> `data-controller="my-feature"`).
- `data-action="event->controller#method"` binds DOM events to controller methods.
- `data-xxx-target="name"` exposes elements as `this.nameTarget` in the controller.
- `data-xxx-name-value="..."` passes values declared in `static values`.

### 3. Use third-party JS via import maps

The project uses Symfony Asset Mapper (no Webpack/Encore). To add a dependency:

```bash
php bin/console importmap:require js-cookie
```

Then import it in your controller:

```js
import Cookies from 'js-cookie';
```

No `npm install` or build step is needed. Asset Mapper handles resolution and serving.

## A controller that only adds to what is there

Many controllers are an extra on a page that works without JavaScript, for example
`assets/controllers/record_pie_controller.js`, which links a slice of the record pie with
its number and draws the pie in once. Keep two rules:

- **JS sets the start state, CSS never hides content on its own.** The pie is complete
  in the server HTML; only a class the controller adds (`.is-drawing`) starts the
  animation, so without JavaScript nothing stays hidden.
- **A visible page never flashes.** Decide from the IntersectionObserver's first report
  whether the element was in view on load; measuring in `connect()` uses the previous
  page's scroll after a Turbo visit. Remove such classes in `disconnect()` and on
  `turbo:before-cache`, so Turbo's snapshot never shows a half-drawn state, and skip the
  animation entirely under `prefers-reduced-motion: reduce`.

A CSS keyframe with only a `from` step (`from { stroke-dasharray: 0 100; }`) animates
towards the value the element's attribute gives, so CSS needs no value per element and
the CSP's ban on `style="…"` is no obstacle.

## Verify

```bash
docker compose exec playwright npx playwright test && make run-tests
```

## Checklist

- [ ] Controller file is in `assets/controllers/` with `_controller.js` suffix
- [ ] Controller imports from `@hotwired/stimulus`
- [ ] Template uses `data-controller`, `data-action`, and `data-xxx-target` attributes
- [ ] No inline `<script>` tags or standalone JS files
- [ ] Lazy-loading comment added if controller is not needed on every page
- [ ] Any new JS dependencies added via `php bin/console importmap:require`
- [ ] Interactive behavior remains usable with keyboard focus and without layout shifts
- [ ] Playwright coverage added or updated for user-visible behavior changes

## See also

- [docs/patterns/add-twig-template.md](add-twig-template.md)
- [docs/architecture/tech-stack.md](../architecture/tech-stack.md)
- [docs/patterns/add-scss-theme.md](add-scss-theme.md)
