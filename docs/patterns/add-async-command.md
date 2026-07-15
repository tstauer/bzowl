# How to Add an Async Command (Message + Handler)

## When to use

Use Symfony Messenger when an operation should run asynchronously (e.g. after an HTTP response).
Typical cases: invitation workflows, notifications, long-running calculations.
The controller dispatches a message; a handler processes it in a worker.

## Files to create/modify

- `src/Message/DoSomethingMessage.php` -- the message DTO
- `src/MessageHandler/DoSomethingMessageHandler.php` -- the handler
- `config/packages/messenger.yaml` -- route the message to the `async` transport
- `src/Event/SomethingHappenedEvent.php` -- domain event class (optional)

## Step-by-step

### 1. Create the message DTO

Messages are `final readonly class` with scalar properties only (entity IDs, not entities).
This ensures safe serialization for the transport.

```php
<?php

declare(strict_types=1);

namespace App\Message;

final readonly class DoSomethingMessage
{
    public function __construct(
        public int $entityId,
        public int $userId,
    ) {
    }
}
```

### 2. Create the handler

Handlers are `final readonly class` with `#[AsMessageHandler]`.
The `__invoke` method receives the message. Fetch entities fresh from the database by ID.
Messenger may retry handlers after failures, so make repeated delivery safe where
possible by checking current entity state before creating duplicates or repeating
irreversible side effects. Log enough structured context to diagnose failures without
logging secrets or private message content.

```php
<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\XxxEntity;
use App\Entity\UserEntity;
use App\Event\SomethingHappenedEvent;
use App\Message\DoSomethingMessage;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsMessageHandler]
final readonly class DoSomethingMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(DoSomethingMessage $message): void
    {
        // 1. Fetch entities by ID (never pass entities through the message)
        $entity = $this->entityManager->getRepository(XxxEntity::class)->find($message->entityId);
        $user = $this->entityManager->getRepository(UserEntity::class)->find($message->userId);

        if (!$entity || !$user) {
            throw new RuntimeException('Entity or user not found.');
        }

        // 2. Validate business rules
        if (!$entity->isEligible()) {
            throw new RuntimeException('Entity is not eligible for this operation.');
        }

        // 3. Apply changes and flush
        $entity->status = 'processed';
        $this->entityManager->flush();

        // 4. Dispatch domain event (optional)
        $this->eventDispatcher->dispatch(new SomethingHappenedEvent($entity));
    }
}
```

### 3. Route the message to the async transport

Add the message class to `config/packages/messenger.yaml` under `routing`:

```yaml
framework:
    messenger:
        routing:
            # ... existing routes
            App\Message\DoSomethingMessage: async
```

### 4. Create a domain event (optional)

Events are `final readonly class` in `src/Event/`. They carry the entity for listeners.

```php
<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\XxxEntity;

final readonly class SomethingHappenedEvent
{
    public function __construct(
        public XxxEntity $entity,
    ) {
    }
}
```

### 5. Dispatch from the controller

```php
use Symfony\Component\Messenger\MessageBusInterface;

$this->messageBus->dispatch(
    new DoSomethingMessage(
        entityId: $xxxEntity->id,
        userId: $user->id,
    )
);

$this->addFlash('success', 'Processing your request...');
```

### 6. Run the worker (development)

```bash
bin/console messenger:consume async -vv
```

## Verify

```bash
docker compose exec php bash -c './bin/phpunit tests/MessageHandler/' && make run-tests
```

## Checklist

- [ ] Message is `final readonly class` with scalar IDs only (no entities)
- [ ] Handler uses `#[AsMessageHandler]` attribute
- [ ] Handler fetches entities fresh from the database by ID
- [ ] Handler validates business rules before applying changes
- [ ] Handler is idempotent or explicitly documents why duplicate delivery cannot repeat side effects
- [ ] Handler logs exceptional paths without exposing secrets or private content
- [ ] Message is routed in `config/packages/messenger.yaml`
- [ ] Domain event dispatched after successful state change (if applicable)
- [ ] Controller shows a flash message (user sees response before handler runs)
- [ ] Worker tested locally with `messenger:consume async -vv`

## See also

- [docs/architecture/async-messaging.md](../architecture/async-messaging.md)
- [docs/patterns/add-controller-action.md](add-controller-action.md)
- [docs/patterns/add-service.md](add-service.md)
