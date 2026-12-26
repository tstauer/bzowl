# Fixtures and Factories

BZOWL uses Foundry (by zenstruck) on top of Doctrine Fixtures to generate seed data for
development and testing.

## Factories

Located in `src/Factory/`. Each factory extends `PersistentObjectFactory`.

| Factory                          | Entity                |
|----------------------------------|-----------------------|
| `UserEntityFactory`              | `UserEntity`          |
| `TeamEntityFactory`              | `TeamEntity`          |
| `MatchEntityFactory`             | `MatchEntity`         |
| `MatchResultEntityFactory`       | `MatchResultEntity`   |
| `ServerEntityFactory`            | `ServerEntity`        |
| `MessageEntityFactory`           | `MessageEntity`       |
| `MessageRecipientEntityFactory`  | `MessageRecipientEntity` |
| `NewsEntityFactory`              | `NewsEntity`          |

Every factory implements two required methods:

- `class()` -- returns the fully qualified class name of the entity
- `defaults()` -- returns an array of default attribute values, typically using Faker

## Stories

Located in `src/Story/`. Stories compose multiple factory calls into reusable scenarios.

| Story              | Purpose                                |
|--------------------|----------------------------------------|
| `DefaultUsersStory`| Named users for manual testing (`admin1`,
  `testuser`, `ts`) plus the E2E personas for the test-only login
  (`/login/test/{username}`): `referee1`, `player1`, `player2`, `teamleader1`, `inbox1`, `reader1`, `captain1`,
  `viewer1`, `viewer2`.
  See the persona table in
  [testing-guide.md](testing-guide.md). |
| `DemoDataStory`    | Generates a full demo dataset for dev: 10+ teams, 30 random users, a league-sized match history (`MATCH_COUNT` = 500 random matches, two per day, so the match list spans many pages), fixed E2E anchor matches, messages, and news (`NEWS_COUNT` = 30 random entries plus curated ones). Every match is entered by a user two hours after it was played, and nobody edits the random ones. Of the anchors, the draw is entered by `referee1` as 5:4 and corrected to 5:5 a day later by `admin1` (ratings replayed, like the edit form), the win is entered by `testuser` and never edited, and it records two players per side (`player1` and `player2` against `referee1` and `testuser`). Three matches have sides without a league team: Red against "Color Team A" (rated for the players only), a fun match of Red against Green, and "Color Team A", "Color Team B", and Blue. `captain1` owns "Captain Team" with three fixture matches against random teams; the last match recorded (highest id) is Captain Team against "Late Team", played `LATE_ENTRY_DAYS` (85) days ago and entered at load time, so the home page's "Latest results" shows a late entry on top. For looking at the pages by eye, `viewer1` owns "Active Team1" (8 official matches, dated so it is active when the fixtures are loaded: lost, lost, won, drawn, won, won, lost, won, plus a fun match) and `viewer2` owns "Active Team2" (one rated match); their opponents come from the random league, never Captain Team, and they are recorded before the late entry. `MatchEntityFactory` defaults the entry time to 10 minutes after the match ended |

## Fixtures Entry Point

`src/DataFixtures/AppFixtures.php` is the single entry point. It loads stories, which
in turn call factories.

### Loading Fixtures

`doctrine:fixtures:load` purges existing data by default. It is safe to run only in
the test environment. Stop and ask the user before loading fixtures in dev or prod.
Use `--append` only when the task explicitly requires preserving existing data.

```bash
bin/console doctrine:fixtures:load
```

Inside Docker:

```bash
docker compose exec php bin/console doctrine:fixtures:load
```

This drops and recreates all data unless `--append` is used.

## Adding a New Factory

1. Create `src/Factory/XxxEntityFactory.php`:

```php
namespace App\Factory;

use App\Entity\XxxEntity;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<XxxEntity>
 */
final class XxxEntityFactory extends PersistentObjectFactory
{
    #[\Override]
    public static function class(): string
    {
        return XxxEntity::class;
    }

    #[\Override]
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->word(),
        ];
    }
}
```

2. Use it in tests or stories:

```php
XxxEntityFactory::createOne(['name' => 'Custom']);
XxxEntityFactory::createMany(5);
```

## Using Factories in Tests

Factories are the preferred way to set up test state. They handle persistence
automatically when used inside a test that extends `KernelTestCase` with the Foundry
trait.

```php
$user = UserEntityFactory::createOne(['username' => 'TestPlayer']);
$team = TeamEntityFactory::createOne(['owner' => $user]);
```

## See also

- [Testing Guide](testing-guide.md) -- using factories inside PHPUnit tests
- [Docker and Environment](docker-and-environment.md) -- running console commands in Docker
