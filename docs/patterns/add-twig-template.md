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
- `time_tag(date, style)` -- shows a date or time; see "Dates and times" below

#### Dates and times

Players arrange matches across time zones, so a misread time means a missed match.
Show every date with `time_tag()` (`src/Twig/Extension/DateTimeExtension.php`),
never with `|date` or `|format_datetime` (`tests/Twig/TemplateDateUsageTest.php`
fails on them):

```twig
{{ time_tag(match.timestamp, 'datetime') }}
```

| Style | Server writes (UTC) | Viewer in Berlin sees | Use for |
|---|---|---|---|
| `full` (default) | Sat, 26 Sep 2026, 23:30 UTC | Sun, 27 Sep 2026, 01:30 UTC+2 | one moment: match played, message sent, last edited |
| `datetime` | Sat 26 Sep 2026, 23:30 UTC | Sun 27 Sep, 01:30 UTC+2 | lists, above all of matches |
| `short` | 26 Sep 2026 | 27 Sep | the day is enough: inbox, last login |
| `month` | Sep 2026 | Sep 2026 | coarse: joined |
| `ago` | 3 h ago, yesterday, 3 days ago, after a week 26 Sep 2026 | the same, 26 Sep | last seen |
| `age` | 3 h ago, 12 days ago, 2 months ago, 4 years ago | the same, no tooltip | beside its date only: `components/date_with_age.html.twig` |

- **Where the zone is shown:** every clock time carries its zone as UTC±n ("UTC",
  "UTC+2", "UTC−4", "UTC+5:30", with a real minus sign), never an abbreviation
  ("CST" is three different zones). Bare dates (`short`, `month`) and relative
  times ("active 1 min ago") carry none: a relative time is the same in every
  zone, and the footer names the zone of the page ("Times in Europe/Berlin
  (UTC+2)"). A match list uses `datetime`, not `short`: players refer to matches by
  day, and the clock time shows why a day may differ from UTC.
- **Two parts:** a date with a clock (`full`, `datetime`) is written as two
  parts, the date and the clock with its zone, each a
  `<span class="when__part">`, with one space between. A second class says
  what a part is (`when__part--date`, `when__part--clock`), never where it
  stands. Neither part breaks inside; a line breaks only between them
  (`assets/styles/components/_time.scss`). A list short of room draws that
  break itself, as the match list of a team does for upright tablets
  (`assets/styles/pages/team.scss`): `.when__part + .when__part::before`, so
  the rule holds whichever part comes first. The order and the comma are
  decided in `DateTimeFormatter::parts()` and `localParts()`
  (`assets/lib/local_time.js`) only; keep both in step. A script that shows a
  date itself writes it with `writtenParts(localParts(…))`, as the end of a
  ban does (`assets/controllers/ban_end_controller.js`). Never cut a written
  date apart, in a template, a script, or a test.
- **Who converts:** the server always writes UTC, so the HTML is the same for every
  visitor and can be cached (`src/Service/DateTimeFormatter.php`). The `when`
  Stimulus controller shows it in the viewer's zone: the profile zone of a
  logged-in player (`<html data-user-timezone>`), else the browser's
  (`assets/lib/local_time.js`, `assets/controllers/when_controller.js`). Without
  JavaScript the UTC text stays, labelled "UTC".
- **The UTC time stays at hand:** hover, tap, or Enter on a converted date opens a
  tooltip with the full UTC time; it is also part of the button text for screen
  readers. Inside a link (a button there is invalid HTML) the date gets a `title`
  instead. Viewers whose offset is zero get no tooltip.
- **Emails** have no browser to convert them: write them with
  `DateTimeFormatter::format()` in the recipient's profile zone (UTC when unset).
- **Form input** of a time is in UTC and says so in its label; pin the field with
  `model_timezone` and `view_timezone` set to `UTC` (`src/Form/Type/MatchEditType.php`).
- Tests: `tests/Service/DateTimeFormatterTest.php` and
  `tests/e2e/local_time.spec.ts` check day boundaries, daylight-saving switches,
  and that no `<time>` shows a clock time without its zone.

### 5. Apply form theming (for forms)

The project uses a custom form theme at `templates/form/form_theme.html.twig`. Forms
automatically pick it up -- no per-template configuration needed.

It switches the browser's own check off (`novalidate`): the website checks, so every problem
shows at once, at its field and in its own words. `required`, `min`, and the like guide the
browser only. Give each such field a constraint with a message that names the fix, and add the
form to `tests/Application/FormsSayWhatIsMissingTest.php`.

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
- [ ] Where the markup of an existing element changed (in a template, or in what a PHP class or a script writes): `tests/` and `design/_tools/` were searched for its classes, selectors, and text, and each test or helper found there still reads what the app writes. A test that sets the element's whole text itself, or a pattern written for the old markup, no longer does.

## See also

- [docs/patterns/add-dto.md](add-dto.md)
- [docs/patterns/add-translation.md](add-translation.md)
- [docs/architecture/request-lifecycle.md](../architecture/request-lifecycle.md)
