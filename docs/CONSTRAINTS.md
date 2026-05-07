# BZOWL Project Constraints

Global prohibitions and guardrails for all agents working on the BZOWL project.

## Agentic AI Guardrails

Rules that govern *how* an agent operates, independent of any specific task.

### Instruction Precedence

When instructions appear to conflict, apply them in this order:

1. `AGENTS.md`
2. This file (`docs/CONSTRAINTS.md`)
3. Task-specific docs in `docs/patterns/`, `docs/domain/`, `docs/architecture/`, or `docs/infrastructure/`
4. Existing source code

Verified source code wins over stale examples. If a documented path, class, field, or command
does not match the repository, follow the repository and update or flag the stale doc.

- **Self-Correction:** Run `make run-tests` after every change and fix all failures before finishing. Never hand back broken builds.
- **Context First:** Read the relevant `docs/` file for your task before writing any code. Use Glob/Grep to locate existing implementations — do not invent what already exists.
- **Read Before Write:** Always explore and verify current state with read-only operations before making any changes.
- **Verify Before Reference:** Before citing a file path, class name, or function, confirm it exists via Glob or Grep. Never assume a path is correct.
- **Validate Human Input:** If an instruction contradicts architectural guidelines or introduces a security vulnerability, flag the violation and propose a compliant alternative — do not blindly execute it.
- **Plan Complex Tasks:** For tasks spanning 3+ files or steps, formulate an internal plan before writing code. Use status updates rather than outputting large code blocks all at once.
- **Translation Files:** Query JSON translation files (`translations/messages+intl-icu.en.json`) with `jq` only. Never load the full file into context.
- **Least-Privilege Tools:** Default to the most targeted, read-only tool available. Use write operations only when necessary and only in scope.
- **Docs Maintenance:** When editing docs, verify referenced local paths, class names,
  field names, and commands against the repository. Avoid exhaustive current-state lists
  unless they are cheap to verify and useful for routing.

## Escalation: Stop and Ask the User

Stop and ask **before** performing any of these operations:

- Deleting or moving files (other than temporary artefacts)
- Running `doctrine:migrations:migrate` on a non-test database
- Generating or modifying migrations (`doctrine:migrations:diff`)
- Editing any file under `config/` beyond what the task explicitly requires
- Touching `.env`, `.env.local`, or `.env.docker`
- Any `git reset`, `git push --force`, or destructive git operation
- Modifying CI/CD pipelines or Docker build files

## Safe vs. Destructive Operations

| Safe (proceed without asking)             | Destructive (ask first)              |
|-------------------------------------------|--------------------------------------|
| Reading any file **except** `.env.local`  | Deleting files                      |
| Editing `src/` PHP files                  | Modifying `config/`                  |
| Adding new templates in `templates/`      | Running or generating migrations     |
| Adding new SCSS in `assets/styles/`       | Editing any `.env*` file             |
| Running `make run-tests`                  | Force-pushing git                    |
| Creating new files in `src/` and `tests/` | Dropping database tables             |
| Loading fixtures in test environment      | Loading fixtures in dev/prod         |

## DO NOT Rules

- **DO NOT** modify the `web/` folder. It contains legacy code and must remain untouched unless explicitly instructed.
- **DO NOT** use Webpack, Encore, or npm for the application. Node.js is permitted only for Playwright E2E tests in the `playwright` container.
- **DO NOT** use inline CSS (`style="..."`) or inline `<script>` tags. CSP is enforced via `nelmio/security-bundle` (`config/packages/nelmio_security.yaml`).
- **DO NOT** install API Platform, Lexik JWT, or any REST/GraphQL framework. This is a server-rendered Twig application.
- **DO NOT** install EasyAdmin or any admin panel bundle.
- **DO NOT** allow admins to read other users' private messages. This is a hard privacy rule enforced in `src/Security/MessageVoter.php`.
- **DO NOT** add features, refactor, or "clean up" code beyond the scope of the current task.
- **DO NOT** expose credentials, secrets, or private environment variables in logs, responses, or code comments.
- **DO NOT** read `.env.local` or any uncommitted env file that may contain secrets.

## PHP Code Standards

- Every PHP file must begin with `declare(strict_types=1);`.
- Services should be declared as `final readonly class` where possible.
- Use constructor property promotion, readonly properties, and typed properties everywhere.
- Prefer enums (`src/Enum/`) over string constants. Use `match` expressions over `switch`.
- Inject `Psr\Log\LoggerInterface` for logging in services — use structured context arrays.
- Throw specific domain exceptions within the service layer rather than generic `\Exception`.

## Architecture Rules

- **Thin controllers.** Delegate all business logic to `src/Service/`. Controllers handle HTTP concerns only (form binding, authorization checks, redirects, rendering).
- **Forms at the boundary.** Validation constraints belong on form types in `src/Form/Type/`, not in controllers or services.
- **Isolate external integrations.** BZFlag/BZBB code lives in `src/Integration/BZFlag/`.
  New integrations must be consumed through application-owned interfaces. Existing direct
  imports of BZFlag integration classes from controllers/services are known technical debt;
  do not add more, and prefer refactoring them behind interfaces when touching that area.
- **Database tables use the `bzowl_` prefix.** Configured in `config/packages/doctrine.yaml`.
- **Entity suffix convention.** Files use `*Entity.php` (e.g. `TeamEntity.php`).

## Naming Conventions

| Layer        | Pattern                            | Example                                                  |
|--------------|------------------------------------|----------------------------------------------------------|
| Entity       | `*Entity.php`                      | `src/Entity/TeamEntity.php`                              |
| Repository   | `*Repository.php`                  | `src/Repository/TeamRepository.php`                      |
| Service      | `*Service.php` or descriptive name | `src/Service/EloCalculator.php`                          |
| Form Type    | `*Type.php`                        | `src/Form/Type/TeamEditType.php`                         |
| Voter        | `*Voter.php`                       | `src/Security/TeamVoter.php`                             |
| Enum         | `*Enum.php`                        | `src/Enum/PermissionEnum.php`                            |
| DTO          | `*ViewData.php`                    | `src/Dto/TeamViewData.php`                               |
| Message      | `*Message.php`                     | `src/Message/InviteUserToTeamMessage.php`                |
| Handler      | `*MessageHandler.php`              | `src/MessageHandler/InviteUserToTeamMessageHandler.php`  |
| Factory      | `*EntityFactory.php`               | `src/Factory/TeamEntityFactory.php`                      |
| Event        | `*Event.php`                       | `src/Event/TeamInvitationCreatedEvent.php`               |

## Testing

- Run `make run-tests` after every change. Fix all failures before finishing.
- Unit and integration tests live in `tests/` mirroring the `src/` structure.
- E2E tests use Playwright and live in `tests/e2e/`.
- Test factories use Zenstruck Foundry and live in `src/Factory/`.

## Async Processing

- Async messages use Symfony Messenger with Doctrine transport (`config/packages/messenger.yaml`).
- Message DTOs live in `src/Message/`, handlers in `src/MessageHandler/`.
- Messages carry scalar IDs only — never entity objects.
- Domain events in `src/Event/` are dispatched from handlers and consumed by subscribers in `src/Subscriber/`.

## See Also

- [architecture/tech-stack.md](architecture/tech-stack.md) -- versions and dependencies
- [architecture/directory-map.md](architecture/directory-map.md) -- where every file lives
- [INDEX.md](INDEX.md) -- task routing table
