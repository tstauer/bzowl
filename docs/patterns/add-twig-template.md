# Add a Twig Template

## When to use

Use this pattern when adding a new page, component, or macro to the frontend. All HTML
output goes through Twig templates -- controllers never return raw HTML. Templates receive
DTOs from controllers and use translation keys for all user-visible text.

## Files to create/modify

- `templates/pages/{domain}/xxx.html.twig` -- new page template
- `templates/components/xxx.html.twig` -- new reusable component (if needed)
- `templates/macros/xxx.html.twig` -- new macro file (if needed)
- `translations/messages+intl-icu.en.json` -- translation keys for new text

## Step-by-step

### 1. Create the template file in the correct directory

Choose the right location:

| Type | Directory | Example |
|------|-----------|---------|
| Page | `templates/pages/{domain}/` | `templates/pages/team/show.html.twig` |
| Component | `templates/components/` | `templates/components/theme_switcher.html.twig` |
| Macro | `templates/macros/` | `templates/macros/menu.html.twig` |
| Error page | `templates/bundles/TwigBundle/Exception/` | `error404.html.twig` |

### 2. Extend the base layout and define blocks

Every page template must extend `base.html.twig`:

```twig
{% extends 'base.html.twig' %}

{% block title %}{{ 'xxx.page.title'|trans }}{% endblock %}

{% block body %}
    <h1>{{ 'xxx.page.heading'|trans }}</h1>

    {# Use DTO properties -- never access entities directly #}
    <p>{{ xxx.name }}</p>

    {% if xxx.canEdit %}
        <a href="{{ path('app_xxx_edit', {id: xxx.id}) }}">
            {{ 'xxx.edit'|trans }}
        </a>
    {% endif %}
{% endblock %}
```

### 3. Use translations for all visible text

Never hardcode user-facing strings. Use the `trans` filter:

```twig
{{ 'team.create.title'|trans }}
{{ 'match.list.heading'|trans }}
```

For ICU placeholders:

```twig
{{ 'team.member.count'|trans({'count': team.memberCount}) }}
```

### 4. Use available Twig extensions

The project provides custom Twig functions:

- `avatar_url(filename)` -- generates the URL for an avatar image
- `theme_current()` -- returns the active theme name
- `theme_choices()` -- returns all available theme values

### 5. Apply form theming (for forms)

The project uses a custom form theme at `templates/form/form_theme.html.twig`. Forms
automatically pick it up -- no per-template configuration needed.

### 6. Style with SCSS classes only

- Reference existing classes from `assets/styles/components/` and `assets/styles/base/`.
- No inline `style` attributes -- Content Security Policy is enforced.
- No inline `<script>` tags -- use Stimulus controllers instead.

### 7. Detail pages: breadcrumb and page actions

Detail pages (a match, team, player, news entry, message) follow one layout:

- **Breadcrumb instead of a back button.** Going back is navigation, not an action:
  include `templates/components/breadcrumb.html.twig` with the parent pages as
  `items` and this page as `current`. No "← Back to …" buttons.
- **Actions beside the title.** Add `has-page-actions` to the header that holds the
  title and put the buttons in a `div.page-actions` after it
  (`assets/styles/components/_page-actions.scss`). They sit beside the title and move
  below it on phones.
- **One primary button per page** -- the page's main action (edit, or join/invite
  where that is what a visitor comes for). Further actions are `btn--secondary`.
- **Delete** is a filled `btn--danger` from `templates/components/delete_button.html.twig`
  (trash icon + label), kept apart from the other actions. Red is only for deleting
  and errors, never for other actions.
- **Icons sparingly.** Buttons are text; the trash icon on delete is the exception
  because it warns.

Reference: `templates/pages/match/show.html.twig`.

## Verify

```bash
docker compose exec php bash -c './bin/console lint:twig templates/' && make run-tests
```

## Checklist

- [ ] Template extends `base.html.twig`
- [ ] `{% block title %}` and `{% block body %}` are defined
- [ ] All visible text uses `{{ 'key'|trans }}` -- no hardcoded strings
- [ ] Translation keys added to `translations/messages+intl-icu.en.json`
- [ ] No inline styles or scripts (CSP enforced)
- [ ] Data comes from DTOs, not raw entities
- [ ] File placed in the correct `templates/` subdirectory
- [ ] Links, buttons, forms, and dynamic regions have accessible names and preserve keyboard navigation
- [ ] Layout is checked on mobile and desktop so text does not overlap or escape containers

## See also

- [docs/patterns/add-dto.md](add-dto.md)
- [docs/patterns/add-translation.md](add-translation.md)
- [docs/architecture/request-lifecycle.md](../architecture/request-lifecycle.md)
