# Add a DTO (View Data Object)

## When to use

Use a DTO when a Twig template needs data from an entity. DTOs decouple entities from
templates, making templates easier to test and preventing accidental lazy-loading in views.
Every piece of data a template needs should come through a `XxxViewData` object.

## Files to create/modify

- `src/Dto/XxxViewData.php` -- new DTO class
- `src/Service/XxxService.php` -- service that builds the DTO from entities
- `templates/pages/{domain}/xxx.html.twig` -- template consuming the DTO

## Step-by-step

### 1. Create the DTO class in `src/Dto/`

Follow the `final readonly` pattern used by all existing DTOs:

```php
<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class XxxViewData
{
    public function __construct(
        public int $id,
        public string $name,
        // add every field the template needs -- no entity references
    ) {
    }
}
```

Rules:
- All properties are `public` constructor-promoted parameters.
- Use scalar types, other DTOs, or arrays of DTOs -- never entity classes.
- Mark the class `final readonly`.
- If the DTO contains a list of child DTOs, use a typed docblock:
  ```php
  /** @var array<int, ChildViewData> */
  public array $children,
  ```

### 2. Build the DTO in a service

Create or update a service to map entity data into the DTO:

```php
public function buildViewData(XxxEntity $entity, bool $canEdit): XxxViewData
{
    return new XxxViewData(
        id: $entity->id,
        name: $entity->name,
        canEdit: $canEdit,
    );
}
```

Resolve permissions and computed values here, not in the template.

### 3. Pass the DTO from the controller to Twig

```php
return $this->render('pages/xxx/show.html.twig', [
    'xxx' => $this->xxxService->buildViewData($entity, $canEdit),
]);
```

### 4. Use the DTO in the template

```twig
<h1>{{ xxx.name }}</h1>
{% if xxx.canEdit %}
    <a href="...">{{ 'xxx.edit'|trans }}</a>
{% endif %}
```

## Verify

```bash
make run-tests
```

## Checklist

- [ ] Class is `final readonly` with `declare(strict_types=1)`
- [ ] No entity classes referenced in DTO properties
- [ ] All template-needed data is covered by DTO fields
- [ ] Permissions / computed flags resolved in the service, not in Twig
- [ ] DTO file lives in `src/Dto/` and follows `XxxViewData` naming

## See also

- [docs/architecture/directory-map.md](../architecture/directory-map.md)
- [docs/architecture/request-lifecycle.md](../architecture/request-lifecycle.md)
- [docs/patterns/add-twig-template.md](add-twig-template.md)
