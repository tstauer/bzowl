# How to Add a Service

## When to use

Add a service when you need to encapsulate business logic that does not belong in a controller.
Services handle persistence, validation, computed data, and coordination between repositories.
Controllers call services; services never call controllers.
When a business rule fails, throw a specific domain exception where one exists or create
one near the domain/service boundary. Avoid generic `\Exception`.

## Files to create/modify

- `src/Service/XxxService.php` -- the service class
- `src/Dto/XxxViewData.php` -- view DTO if the service prepares data for templates (optional)

## Step-by-step

### 1. Create the service class

Services are `final readonly class`. Dependencies are injected via constructor promotion.
Autowiring registers the service automatically -- no `services.yaml` entry needed.

```php
<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\XxxEntity;
use App\Entity\UserEntity;
use App\Repository\XxxRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class XxxService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private XxxRepository $repository,
    ) {
    }
}
```

### 2. Add create/update methods

Accept the acting user for audit logging. Use `EntityManagerInterface` for persistence.

```php
public function createXxx(UserInterface $user, XxxEntity $entity): void
{
    $this->entityManager->persist($entity);
    $this->entityManager->flush();

    $this->logger->info('Xxx created: {name}', [
        'name' => $entity->name,
        'userId' => $user instanceof UserEntity ? $user->id : null,
        'userName' => $user->getUserIdentifier(),
    ]);
}

public function updateXxx(UserInterface $user, XxxEntity $entity): void
{
    $this->entityManager->persist($entity);
    $this->entityManager->flush();

    $this->logger->info('Xxx {name} updated', [
        'name' => $entity->name,
        'userId' => $user instanceof UserEntity ? $user->id : null,
    ]);
}
```

### 3. Add delete methods

Use `$this->logger->notice()` for destructive operations.

```php
public function deleteXxx(UserInterface $user, XxxEntity $entity): void
{
    $this->entityManager->remove($entity);
    $this->entityManager->flush();

    $this->logger->notice('Xxx {name} deleted by {userName}', [
        'name' => $entity->name,
        'userId' => $user instanceof UserEntity ? $user->id : null,
        'userName' => $user->getUserIdentifier(),
    ]);
}
```

### 4. Add view data methods (if needed)

Services prepare view DTOs so templates never receive raw entities.

```php
public function getViewData(XxxEntity $entity): XxxViewData
{
    return new XxxViewData(
        $entity->id,
        $entity->name,
        $entity->created,
    );
}

public function getListViewData(): array
{
    $items = $this->repository->findAllActive();

    return array_map(
        fn(XxxEntity $item) => $this->getViewData($item),
        $items,
    );
}
```

A list must not run a query per item: load what the items need for all of them at once
(`TeamService::getListViewData()`), and check it with a test like
`tests/Application/TeamPagesQueryCountTest.php`.

### 5. Create the view DTO (if needed)

```php
<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class XxxViewData
{
    public function __construct(
        public ?int $id,
        public string $name,
        public ?\DateTimeImmutable $created,
    ) {
    }
}
```

## Verify

```bash
make run-tests
```

## Checklist

- [ ] Service is `final readonly class` in `src/Service/`
- [ ] Dependencies injected via constructor promotion
- [ ] `EntityManagerInterface` used for persistence (not the repository)
- [ ] `LoggerInterface` used for audit logging (`info` for creates/updates, `notice` for deletes)
- [ ] Log messages include user ID and relevant entity identifiers
- [ ] Business-rule failures use specific domain exceptions, not generic exceptions
- [ ] View DTOs are `final readonly class` in `src/Dto/`
- [ ] No `services.yaml` registration needed (autowiring handles it)

## See also

- [docs/patterns/add-entity.md](add-entity.md)
- [docs/patterns/add-controller-action.md](add-controller-action.md)
- [docs/architecture/directory-map.md](../architecture/directory-map.md)
