# Database and Migrations

Doctrine ORM conventions, entity patterns, and migration workflow in BZOWL.

## Doctrine Configuration

Configuration lives in `config/packages/doctrine.yaml`.

```yaml
doctrine:
    dbal:
        url: '%env(resolve:DATABASE_URL)%'
        default_table_options:
            charset: utf8mb4
            collation: utf8mb4_general_ci
    orm:
        naming_strategy: doctrine.orm.naming_strategy.underscore_number_aware
        auto_mapping: true
        mappings:
            App:
                type: attribute
                dir: '%kernel.project_dir%/src/Entity'
                prefix: 'App\Entity'
```

Key choices:

- **Database:** MySQL 8.0 preferred
- **Mapping type:** PHP attributes (`#[ORM\...]`), not XML or YAML
- **Naming strategy:** `underscore_number_aware` (e.g., `matchResult` becomes `match_result`)
- **Character set:** `utf8mb4` with the collation `utf8mb4_general_ci` for every table, so
  every text can hold an emoji; see [Text and Emoji](#text-and-emoji)

## Entity Conventions

All entities live in `src/Entity/` and follow these patterns:

### Naming

- Entity classes are suffixed with `Entity` (e.g., `TeamEntity`, `UserEntity`)
- Table names are prefixed with `bzowl_` (e.g., `bzowl_team`, `bzowl_user`)
- Repository classes are suffixed with `Repository` and extend `ServiceEntityRepository`

### Property Style

Entities use **public properties** (not private with getters/setters) combined
with **constructor property promotion** where appropriate:

```php
#[ORM\Entity(repositoryClass: TeamRepository::class)]
#[ORM\Table(name: 'bzowl_team')]
class TeamEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 30, unique: true)]
    public string $name = 'think of a good name';
}
```

### Date Fields

All date/time fields are `DateTimeImmutable` stored as UTC instants:

```php
#[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
public DateTimeImmutable $createdAt;
```

- The type converts every value to UTC before writing and hands it back in UTC,
  so the stored instant never depends on the PHP default timezone or on the
  offset a value was created with. `DATETIMETZ_IMMUTABLE` does not do this on
  MySQL or SQLite: both store a plain `DATETIME`, the offset is dropped, and the
  hour that repeats when daylight saving time ends collapses two instants into one.
- Query parameters are not inferred from the column: pass the type explicitly
  whenever a date is compared in DQL, e.g.
  `->setParameter('since', $since, Types::DATETIME_UTC_IMMUTABLE)`.
- Convert to a viewer's timezone only for display: pages carry UTC and the
  browser converts it (`time_tag()`, see
  [patterns/add-twig-template.md](../patterns/add-twig-template.md#dates-and-times)).
  Form input stays in UTC and says so.
- Guarded by `tests/Entity/DateTimeMappingTest.php`.

### Text and Emoji

MySQL's `utf8mb3` (its old name is `utf8`) cannot store an emoji: saving one is an
error 500. Two things have to be `utf8mb4`:

- **The tables.** `default_table_options` puts `utf8mb4` and `utf8mb4_general_ci` into every
  `CREATE TABLE` that `doctrine:migrations:diff` writes, and a new column takes the character
  set of its table. Name the same two in SQL written by hand. The collation matters too:
  MySQL refuses to compare two columns whose collations differ.
- **The connection:** `charset=utf8mb4` in `DATABASE_URL`.

`bzowl_static_pages.page` is the one exception, because an index over 1,000 `utf8mb4`
characters is longer than MySQL allows. `utf8mb4_general_ci` compares without case or
accents, and all emoji count as equal: two unique names cannot differ in an emoji only.

The tests run on SQLite, which stores everything. So
`tests/Migrations/TextCharsetTest.php` reads the migrations and fails when a table or a new
column names another character set; `tests/e2e/messages.spec.ts` sends an emoji through MySQL.

### Collections

`OneToMany` and `ManyToMany` associations are initialized as `ArrayCollection`
in the entity constructor:

```php
public function __construct()
{
    $this->members = new ArrayCollection();
    $this->matchHistory = new ArrayCollection();
}
```

### Enum Columns

PHP enums are stored directly using the `enumType` parameter:

```php
#[ORM\Column(enumType: SomeEnum::class)]
public SomeEnum $status;
```

## Database Schema

### Primary Tables

| Table                          | Entity                    | Purpose                          |
|--------------------------------|---------------------------|----------------------------------|
| `bzowl_user`                   | `UserEntity`              | Player accounts and profiles     |
| `bzowl_team`                   | `TeamEntity`              | League teams                     |
| `bzowl_match`                  | `MatchEntity`             | Scheduled/played matches         |
| `bzowl_match_result`           | `MatchResultEntity`       | Per-team results for a match     |
| `bzowl_server`                 | `ServerEntity`             | Game servers                     |
| `bzowl_server_api_token`       | `ServerApiTokenEntity`    | Match API token per game server (hash only) |
| `bzowl_match_report`           | `MatchReportEntity`       | Receipt of a match a game server reported |
| `bzowl_message`                | `MessageEntity`           | Internal messaging               |
| `bzowl_message_recipient`      | `MessageRecipientEntity`  | Message delivery tracking        |
| `bzowl_team_invitation`        | `TeamInvitationEntity`    | Pending team invitations         |
| `bzowl_static_pages`           | `StaticPagesEntity`       | CMS content pages                |
| `bzowl_static_page_version`    | `StaticPageVersionEntity` | Every saved text of a CMS page   |
| `bzowl_cms_paths`              | `PathEntity`              | URL paths for CMS pages          |

### Join Tables

| Table                              | Purpose                              |
|------------------------------------|--------------------------------------|
| `bzowl_message_addressed_teams`    | Messages addressed to teams          |
| `bzowl_message_addressed_users`    | Messages addressed to individual users |

## Migration Workflow

Doctrine Migrations manages schema changes. Migrations live in the `migrations/`
directory.

**Baseline:** `Version20260918182715` is a full-schema rollup and the first and only
migration a fresh database needs (it replaced earlier incremental migrations that had no
create-table base). Databases that already match the current schema must adopt it once
instead of running it:

```bash
bin/console doctrine:migrations:sync-metadata-storage
bin/console doctrine:migrations:version --add --all
```

**Approval required:** Generating migrations with `doctrine:migrations:diff` and running
`doctrine:migrations:migrate` are escalation operations. Stop and ask the user before
running either command, except when a user has explicitly approved the exact operation
and target environment. Never run migrations against a non-test database without explicit
confirmation.

### Creating a Migration

1. **Modify the entity** -- Add, change, or remove properties and their ORM attributes
2. **Ask for approval to generate the migration.** Then run:
   ```bash
   bin/console doctrine:migrations:diff
   ```
   This compares the current entity metadata against the database schema and
   generates a migration class with the required SQL.
3. **Review the migration** -- Always inspect the generated file in `migrations/`
   before applying. Verify column types, nullable settings, foreign keys, and
   [the character set](#text-and-emoji).
4. **Ask for approval to apply the migration.** Then run:
   ```bash
   bin/console doctrine:migrations:migrate
   ```
5. **Run the test suite:**
   ```bash
   make run-tests
   ```

### Important Notes

- Never edit entities and run migrations without reviewing the generated SQL
- The `auto_setup=0` on the Messenger transport means the `messenger_messages`
  table must exist before the app processes async messages (see
  [Async Messaging](async-messaging.md))
- Test environments use a database name suffix (`_test`) configured in the
  `when@test` section of `doctrine.yaml`

## Key Files

| Purpose              | Path                                |
|----------------------|-------------------------------------|
| Doctrine config      | `config/packages/doctrine.yaml`     |
| Entities             | `src/Entity/*Entity.php`            |
| Repositories         | `src/Repository/*Repository.php`    |
| Migrations           | `migrations/`                       |

## See Also

- [Request Lifecycle](request-lifecycle.md) -- How entities are resolved from route parameters
- [Async Messaging](async-messaging.md) -- Doctrine transport for Symfony Messenger
