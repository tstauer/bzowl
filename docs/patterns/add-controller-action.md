# How to Add a Controller Action

## When to use

Add a controller action when you need a new page or endpoint in the application.
Controllers are thin -- they handle HTTP concerns (routing, authorization, request/response)
and delegate business logic to services.

## Files to create/modify

- `src/Controller/XxxController.php` -- the controller (create or extend)
- `templates/pages/xxx/action.html.twig` -- the Twig template
- `src/Service/XxxService.php` -- service for business logic (if needed)

## Step-by-step

### 1. Create or open the controller

Controllers must be `final class` and extend `AbstractController`.
Inject shared dependencies via constructor; use parameter injection for action-specific needs.

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\XxxEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Service\XxxService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class XxxController extends AbstractController
{
    public function __construct(
        private readonly XxxService $xxxService,
    ) {
    }
}
```

### 2. Add a read action (show/list)

Use `#[IsGranted]` with a `PermissionEnum` value. Symfony auto-resolves entities from route parameters.

```php
#[Route('/xxx/{id}/show', name: 'app_xxx_show')]
#[IsGranted(PermissionEnum::XXX_VIEW->value, subject: 'xxxEntity')]
public function show(XxxEntity $xxxEntity): Response
{
    $viewData = $this->xxxService->getViewData($xxxEntity);

    return $this->render('pages/xxx/show.html.twig', [
        'xxx' => $viewData,
    ]);
}
```

### 3. Add a write action (create/edit)

For form handling, use `#[CurrentUser]` to get the logged-in user.
Follow the `handleRequest` / `isSubmitted` / `isValid` pattern.

```php
#[Route('/xxx/{id}/edit', name: 'app_xxx_edit')]
#[IsGranted(PermissionEnum::XXX_EDIT->value, subject: 'xxxEntity')]
public function edit(
    Request $request,
    XxxEntity $xxxEntity,
    #[CurrentUser] UserEntity $user,
): Response {
    $form = $this->createForm(XxxEditType::class, $xxxEntity);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $this->xxxService->updateXxx($user, $form->getData());

        return $this->redirectToRoute('app_xxx_show', ['id' => $xxxEntity->id]);
    }

    return $this->render('pages/xxx/edit.html.twig', [
        'form' => $form,
    ]);
}
```

### 4. Dispatch an async message (optional)

For async operations, inject `MessageBusInterface` and dispatch a message with scalar IDs.

```php
#[Route('/xxx/{id}/process', name: 'app_xxx_process', methods: ['POST'])]
#[IsGranted(PermissionEnum::XXX_EDIT->value, subject: 'xxxEntity')]
public function process(
    XxxEntity $xxxEntity,
    #[CurrentUser] UserEntity $user,
): Response {
    $this->messageBus->dispatch(
        new ProcessXxxMessage(entityId: $xxxEntity->id, userId: $user->id)
    );

    $this->addFlash('success', 'Processing your request...');

    return $this->redirectToRoute('app_xxx_show', ['id' => $xxxEntity->id]);
}
```

## Verify

```bash
docker compose exec php bash -c './bin/console debug:router | grep <route_name>' && make run-tests
```

## Checklist

- [ ] Controller is `final class` extending `AbstractController`
- [ ] Route attribute uses `name: 'app_xxx_action'` convention
- [ ] `#[IsGranted]` uses `PermissionEnum` values (with `subject:` for entity-level checks)
- [ ] `#[CurrentUser]` is used instead of `$this->getUser()` when the type matters
- [ ] Business logic is in the service, not the controller
- [ ] Template lives in `templates/pages/xxx/action.html.twig`
- [ ] POST-only routes specify `methods: ['POST']`

## See also

- [docs/architecture/request-lifecycle.md](../architecture/request-lifecycle.md)
- [docs/architecture/security-model.md](../architecture/security-model.md)
- [docs/patterns/add-form-type.md](add-form-type.md)
