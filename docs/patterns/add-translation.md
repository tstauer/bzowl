# Add a Translation

## When to use

Use this pattern whenever adding user-visible text to templates or PHP code. The project
uses ICU message format with a single JSON translation file. All strings must go through
the translation system -- no hardcoded text in templates or controllers.

## Files to create/modify

- `translations/messages+intl-icu.en.json` -- add new translation keys

## Step-by-step

### 1. Check if a key already exists

The translation file is large. Never load the full file into context. Use `jq` to query:

```bash
jq '.["team.create.title"]' translations/messages+intl-icu.en.json
```

To search for keys matching a prefix:

```bash
jq 'to_entries | map(select(.key | startswith("team."))) | from_entries' \
    translations/messages+intl-icu.en.json
```

### 2. Add the translation key

Open `translations/messages+intl-icu.en.json` and add the key in the correct alphabetical
position. Use dot notation following the `{domain}.{page}.{element}` convention:

```json
{
    "match.list.heading": "Matches",
    "match.list.no_results": "No matches found.",
    "team.create.title": "Create a Team",
    "team.member.count": "{count, plural, one {# member} other {# members}}"
}
```

Key naming rules:
- Domain prefix: `team.`, `match.`, `message.`, `user.`, `server.`
- Page or action next: `create.`, `edit.`, `list.`, `show.`
- Element last: `title`, `heading`, `button`, `label`, `placeholder`
- Example: `team.create.submit_button`

### 3. Use in a Twig template

Simple key:

```twig
<h1>{{ 'team.create.title'|trans }}</h1>
```

With ICU parameters:

```twig
<p>{{ 'team.member.count'|trans({'count': team.memberCount}) }}</p>
```

### 4. Use in PHP code

Inject `TranslatorInterface` and call `trans()`:

```php
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class XxxService
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function getLabel(): string
    {
        return $this->translator->trans('xxx.label');
    }
}
```

With ICU parameters in PHP:

```php
$this->translator->trans('team.member.count', ['count' => $memberCount]);
```

### 5. ICU message format reference

Plurals:

```
{count, plural, one {# item} other {# items}}
```

Select (gender, status, etc.):

```
{status, select, active {Active} inactive {Inactive} other {Unknown}}
```

## Verify

```bash
docker compose exec php bash -c 'jq empty translations/*.json' && make run-tests
```

## Checklist

- [ ] Key follows `{domain}.{page}.{element}` dot notation
- [ ] Key added in alphabetical position in the JSON file
- [ ] ICU message format used for plurals and variable text
- [ ] No hardcoded user-facing strings in templates or PHP
- [ ] Verified key renders correctly with `{{ 'key'|trans }}`
- [ ] JSON file remains valid (no trailing commas, proper escaping)

## See also

- [docs/patterns/add-twig-template.md](add-twig-template.md)
- [docs/architecture/directory-map.md](../architecture/directory-map.md)
- [docs/CONSTRAINTS.md](../CONSTRAINTS.md)
