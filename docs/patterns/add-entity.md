# How to Add an Entity

## When to use

Add a new entity when you need to persist a new domain concept to the database.
Every database table maps to one entity class in `src/Entity/`.
Use this pattern whenever you introduce a new resource (e.g. tournament, news post).

## Files to create/modify

- `src/Entity/XxxEntity.php` -- the entity class
- `src/Repository/XxxRepository.php` -- the repository class
- `migrations/VersionYYYYMMDDHHMMSS.php` -- auto-generated migration (requires user approval)

## Step-by-step

### 1. Create the entity class

All entities live in `src/Entity/` and follow the `XxxEntity` naming convention.
Use public properties (not private with getters). Use `DateTimeImmutable` for dates.
Initialize collections in the constructor.

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\XxxRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: XxxRepository::class)]
#[ORM\Table(name: 'bzowl_xxx')]
class XxxEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 100)]
    public string $name = '';

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public ?DateTimeImmutable $created = null;

    #[ORM\OneToMany(targetEntity: RelatedEntity::class, mappedBy: 'xxx')]
    public Collection $items;

    public function __construct()
    {
        $this->items = new ArrayCollection();
        $this->created = new DateTimeImmutable();
    }
}
```

Key conventions from the project:
- Table names are prefixed with `bzowl_` (e.g. `bzowl_team`, `bzowl_match`).
- `?int $id = null` for the auto-increment primary key.
- Use `Types::DATETIME_UTC_IMMUTABLE` for timestamps (UTC instants; see
  [database-and-migrations.md](../architecture/database-and-migrations.md#date-fields)).
- Boolean flags default to a sensible value (e.g. `public bool $isActive = true;`).

### 2. Create the repository

```php
<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\XxxEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class XxxRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, XxxEntity::class);
    }
}
```

### 3. Generate and review the migration

Stop and ask the user before generating a migration. `doctrine:migrations:diff`
modifies the `migrations/` directory and may depend on the current database schema.

```bash
bin/console doctrine:migrations:diff
```

Review the generated file in `migrations/` before running it.

### 4. Run the migration

Stop and ask the user before running a migration. Never run migrations against a
non-test database without explicit confirmation of the target environment.

```bash
bin/console doctrine:migrations:migrate
```

## Verify

```bash
docker compose exec php bash -c './bin/console doctrine:schema:validate' && make run-tests
```

## Checklist

- [ ] Entity class is in `src/Entity/` with the `XxxEntity` naming convention
- [ ] Table name uses the `bzowl_` prefix
- [ ] Repository extends `ServiceEntityRepository` and is linked via `repositoryClass`
- [ ] Collections are initialized in the constructor
- [ ] Dates use `DateTimeImmutable`, not `DateTime`
- [ ] Migration file has been reviewed before running
- [ ] Migration runs without errors on a clean database

## See also

- [docs/architecture/database-and-migrations.md](../architecture/database-and-migrations.md)
- [docs/architecture/directory-map.md](../architecture/directory-map.md)
- [docs/CONSTRAINTS.md](../CONSTRAINTS.md)
