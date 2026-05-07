# Add a Test

## When to use

Use this pattern whenever adding or modifying application logic. The project uses PHPUnit
for unit/integration tests and Playwright for end-to-end browser tests. PHPUnit runs in
strict mode -- tests that produce warnings or deprecations are marked as failures.

## Files to create/modify

- `tests/{mirror-of-src}/XxxTest.php` -- new PHPUnit test class
- `tests/e2e/xxx.spec.ts` -- new Playwright E2E test (if needed)
- `src/Factory/XxxEntityFactory.php` -- Foundry factory (if entity is new)
- `src/Story/XxxStory.php` -- Foundry story for test fixtures (if needed)

## Step-by-step

### 1. Voter test (data-provider pattern)

Based on `tests/Security/TeamVoterTest.php`. Use `#[DataProvider]` for combinatorial
permission checks:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\XxxEntity;
use App\Entity\UserEntity;
use App\Security\XxxVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class XxxVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    public static function provideDecisions(): array
    {
        return [
            'anonymous denied' => [null, VoterInterface::ACCESS_DENIED],
            'user with permission granted' => [
                new UserEntity()->setPermissions(['xxx.view']),
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideDecisions')]
    public function testDecisions(?UserEntity $user, int $expected): void
    {
        $voter = new XxxVoter();
        $token = $this->makeToken($user);

        $result = $voter->vote($token, new XxxEntity(), ['xxx.view']);

        $this->assertSame($expected, $result);
    }
}
```

### 2. Service test

For services that transform data or contain business logic:

```php
class XxxServiceTest extends TestCase
{
    public function testBuildViewData(): void
    {
        $entity = new XxxEntity();
        $entity->name = 'Test';

        $service = new XxxService();
        $result = $service->buildViewData($entity);

        $this->assertInstanceOf(XxxViewData::class, $result);
        $this->assertSame('Test', $result->name);
    }
}
```

### 3. Message handler test (integration)

For Messenger handlers that need the container:

```php
class XxxHandlerTest extends KernelTestCase
{
    public function testHandleMessage(): void
    {
        self::bootKernel();
        $handler = self::getContainer()->get(XxxHandler::class);

        $handler(new XxxMessage(id: 1));

        // assert side effects
    }
}
```

### 4. Foundry factories

Each entity has a factory in `src/Factory/`. Use them to create test fixtures:

```php
use App\Factory\UserEntityFactory;
use App\Factory\TeamEntityFactory;

$user = UserEntityFactory::createOne(['name' => 'Alice']);
$team = TeamEntityFactory::createOne(['owner' => $user]);
```

Stories in `src/Story/` compose multiple factories for complex scenarios.

### 5. Playwright E2E test

E2E tests live in `tests/e2e/` and run in Docker. Config is at `playwright.config.ts`:

```ts
import { test, expect } from '@playwright/test';

test('xxx page loads', async ({ page }) => {
    await page.goto('/xxx');
    await expect(page.locator('h1')).toContainText('Expected Heading');
});
```

### Running tests

```bash
# All tests (PHPUnit + Playwright)
make run-tests

# PHPUnit only
php bin/phpunit

# Single test file
php bin/phpunit tests/Security/XxxVoterTest.php

# Playwright only
npx playwright test
```

## Checklist

- [ ] Test class mirrors `src/` directory structure under `tests/`
- [ ] `declare(strict_types=1)` at the top of the file
- [ ] Data providers used for combinatorial test cases
- [ ] No warnings or deprecations (strict mode is on in `phpunit.xml`)
- [ ] Test runs green with `make run-tests`
- [ ] Foundry factory created if testing a new entity

## See also

- [docs/architecture/security-model.md](../architecture/security-model.md)
- [docs/patterns/add-dto.md](add-dto.md)
- [docs/CONSTRAINTS.md](../CONSTRAINTS.md)
