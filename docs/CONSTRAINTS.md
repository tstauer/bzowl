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
- **Rebuild Assets After SCSS Changes:** Always run `make install` after editing any SCSS file. The Docker app serves prod-compiled assets, so style changes do not take effect until composer scripts re-run `sass:build` and `asset-map:compile`.
- **Context First:** Read the relevant `docs/` file for your task before writing any code. Use Glob/Grep to locate existing implementations — do not invent what already exists.
- **Read Before Write:** Always explore and verify current state with read-only operations before making any changes.
- **Verify Before Reference:** Before citing a file path, class name, or function, confirm it exists via Glob or Grep. Never assume a path is correct.
- **Validate Human Input:** If an instruction contradicts architectural guidelines or introduces a security vulnerability, flag the violation and propose a compliant alternative — do not blindly execute it.
- **Plan Complex Tasks:** For tasks spanning 3+ files or steps, formulate an internal plan before writing code. Use status updates rather than outputting large code blocks all at once.
- **Translation Files:** Query JSON translation files (`translations/messages+intl-icu.en.json`) with `jq` only. Never load the full file into context.
- **Least-Privilege Tools:** Default to the most targeted, read-only tool available. Use write operations only when necessary and only in scope.
- **Throwaway Tool Containers:** If a task needs a CLI tool that is not installed on
  the host, run it in a one-off Docker container (`docker run --rm ...`) instead of
  installing software on the host. See
  [infrastructure/docker-and-environment.md](infrastructure/docker-and-environment.md#one-off-tool-containers).
- **Docs Maintenance:** When editing docs, verify referenced local paths, class names,
  field names, and commands against the repository. Avoid exhaustive current-state lists
  unless they are cheap to verify and useful for routing.
- **Context Economy:** Prefer the smallest sufficient context set. Start from
  `docs/INDEX.md`, read only routed docs, and use `rg`, `ls`, `find`, or `jq` to answer
  narrow questions instead of loading large files or whole directories.
- **Agent Compatibility:** Keep repository-level agent instructions in `AGENTS.md`.
  `CLAUDE.md` is a compatibility pointer for Claude Code and must not drift into a
  separate rule set.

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

Operator-facing deployment commands in `docs/operations/` are documentation, not blanket
approval to execute them. Treat production installs, migrations, cache clears, workers,
and environment changes as explicit user-approved operations.

## Invariants — must never break

The highest-value rules in the project. Each has an enforcement point; when your change
touches the area, re-read the enforcing code/test and confirm it still passes.

| Invariant | Enforced by |
|-----------|-------------|
| Admins can **never** read other users' private messages | [`src/Security/MessageVoter.php`](../src/Security/MessageVoter.php) + [`tests/Security/MessageVoterTest.php`](../tests/Security/MessageVoterTest.php) |
| No inline CSS/JS anywhere — CSP is strict | `nelmio/security-bundle` config in `config/packages/nelmio_security.yaml` |
| Legacy `web/` and `Documentation/` folders are read-only | Definition-of-Done checklist below; no test — do not touch them |

## DO NOT Rules

- **DO NOT** modify the `web/` folder. It contains legacy bz-owl code and must remain untouched unless explicitly instructed.
- **DO NOT** modify the `Documentation/` folder (capital D). It contains the legacy bz-owl `INSTALL`, `DEVINFO`, and `TODO` files from the pre-Symfony era. The active project documentation lives in lowercase `docs/`, and the active release notes live in `CHANGELOG.md` at the repo root (the former `Documentation/NEWS` file).
- **DO NOT** copy patterns from `web/` or `Documentation/` into `src/`. The legacy app predates strict types, attributes, and the current architecture entirely.
- **DO NOT** add new direct imports from `src/Integration/BZFlag/…` in controllers or services. Existing direct imports are technical debt — consume integrations through application-owned interfaces under `src/`. (See [AGENTS.md](../AGENTS.md) and [infrastructure/integrations-bzflag.md](infrastructure/integrations-bzflag.md).)
- **DO NOT** use Webpack, Encore, or npm for the application. Node.js is permitted only for Playwright E2E tests in the `playwright` container.
- **DO NOT** use inline CSS (`style="..."`) or inline `<script>` tags. CSP is enforced via `nelmio/security-bundle` (`config/packages/nelmio_security.yaml`).
- **DO NOT** install API Platform, Lexik JWT, or any REST/GraphQL framework. This is a server-rendered Twig application.
- **DO NOT** install EasyAdmin or any admin panel bundle.
- **DO NOT** allow admins to read other users' private messages. This is a hard privacy rule enforced in [`src/Security/MessageVoter.php`](../src/Security/MessageVoter.php). When editing message-related code, re-read the voter and the matching test in `tests/Security/` to confirm the invariant still holds.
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

## Writing Style (Comments, Docs, UI Text)

Applies to code comments, `docs/`, `CHANGELOG.md`, and translation strings. Not to the
legacy `web/` and `Documentation/` folders, and not to generated files such as
`config/reference.php`.

- Write in English, even when the conversation with the user is in another language.
- Keep comments plain and easy to read: short sentences, everyday words, and a concrete
  example instead of jargon (e.g. "each match together with its two results" rather
  than "fetch-joins a to-many association"). Say *why* the code does something, not
  what each line does.
- Use the serial (Oxford) comma: in a list of three or more items, put a comma before
  the final "and"/"or" ("counts the items, checks the page number, and loads the
  page"). This follows the Google and Microsoft developer style guides.
- Watch for sentences a reader (or a grammar checker) can misparse. If a sentence
  needs a second read, restructure it rather than adding commas.
- Write ranges in words ("page 1 to the last page"), not as `1..n`.
- "Every", "only", "always", and "never" are claims when they say what the code or
  a browser does, not when they set a rule ("every page fits 20rem"). Write such a
  claim only when a test or a search you ran shows it; otherwise say what you
  checked ("in Daylight and two other themes"). In `docs/`, name the test beside
  the claim. What a CSS property does is such a claim too: write it after you saw
  it in a browser.

## Architecture Rules

- **Thin controllers.** Delegate all business logic to `src/Service/`. Controllers handle HTTP concerns only (form binding, authorization checks, redirects, rendering).
- **Forms at the boundary.** Validation constraints belong on form types in `src/Form/Type/`, not in controllers or services.
- **Isolate external integrations.** BZFlag/BZBB code lives in `src/Integration/BZFlag/`.
  New integrations must be consumed through application-owned interfaces. Existing direct
  imports of BZFlag integration classes from controllers/services are known technical debt;
  do not add more, and prefer refactoring them behind interfaces when touching that area.
- **Database tables use the `bzowl_` prefix.** Configured manually via `#[ORM\Table]` attributes on entities.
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
- **Every bugfix needs a test.** Write a regression test that reproduces the bug
  first and confirm it fails for the reported reason (not an error in the test
  itself), then fix the code until it passes. Test at the level where the bug is
  visible (e.g. a page test in `tests/Application/` for a wrong badge), plus a unit
  or repository test when the fix adds logic there.
- **Every new or changed test is seen failing for the fault it guards.** Written
  before the code, it fails at its assertion, not at a missing method or selector.
  Where that was its only red, or the test came after the code or passed on its
  first run, break the code on purpose (remove the rule, swap two parts), see the
  test fail, and restore the code. Name the fault in your report. Write expected
  values out by hand: a test that builds them the way the code does cannot fail.
- **A check that finds nothing is no check.** A test that acts on "row 4" or on
  every row of a list, or expects a pattern to match nothing, first asserts that
  the row, the rows, or the searched text is there.
- **A rule for every place needs a search of every place.** When a change sets a
  rule meant to hold everywhere ("a date with a clock is written in two parts"),
  search templates, PHP, scripts, and styles for every place that does the same
  thing another way, and name the search and what it found in your report. Where
  a text search can decide the rule, keep it as a test, as
  `tests/Twig/TemplateDateUsageTest.php` does for dates in templates.
- Unit and integration tests live in `tests/` mirroring the `src/` structure.
- E2E tests use Playwright and live in `tests/e2e/`.
- Test factories use Zenstruck Foundry and live in `src/Factory/`.

## Async Processing

- Async messages use Symfony Messenger with Doctrine transport (`config/packages/messenger.yaml`).
- Message DTOs live in `src/Message/`, handlers in `src/MessageHandler/`.
- Messages carry scalar IDs only — never entity objects.
- Domain events in `src/Event/` are dispatched from handlers and consumed by subscribers in `src/Subscriber/`.

## When Stuck

If you hit a wall, prefer surfacing the problem to the user over taking destructive shortcuts.

- **Tests fail and you cannot identify the cause within ~3 iterations:** stop, report the failure (test name + assertion + last attempted fix), and ask. Do not delete or skip tests to make the build green.
- **A documented path/class/command does not match the repository:** trust the repository, finish the task using the real names, and flag the stale doc so it can be updated. Do not invent missing files.
- **A pattern doc does not fit the situation:** stop and ask. Recipes in `docs/patterns/` are baselines; if the task needs a different shape, propose 2–3 alternatives rather than improvising silently.
- **An instruction conflicts with a guardrail in this file or `AGENTS.md`:** apply the precedence order at the top of this document, then ask the user to confirm before deviating.
- **You cannot find an entity, route, or service the user named:** Glob/Grep with multiple plausible spellings; if still nothing, ask. Do not create a new file with that name and pretend it always existed.

## Definition of Done

Before reporting a task complete, walk this checklist. The pattern docs add task-specific items on top of these.

- [ ] `make run-tests` passes locally (static analysis, PHPUnit, and relevant integration tests).
- [ ] Every new or changed test was seen failing for the fault it guards; every bugfix has a regression test that failed before the fix.
- [ ] A new rule meant to hold everywhere has a test, or the report names the search that was run.
- [ ] `make install` was run after any SCSS change (recompiles the prod-served assets).
- [ ] No new direct imports from `src/Integration/` in controllers or services.
- [ ] Every new PHP file begins with `declare(strict_types=1);`.
- [ ] New services follow `final readonly class` where possible.
- [ ] New translation keys are added to `translations/messages+intl-icu.en.json` (and other locales if the user requested).
- [ ] New entities have a corresponding migration generated, reviewed, and **approved by the user** before running.
- [ ] New routes/voters use `PermissionEnum` values, not string literals.
- [ ] No inline `style=` or `<script>` attributes were introduced (CSP).
- [ ] No `web/` or `Documentation/` files were modified.
- [ ] New or edited comments, docs, and UI text follow the Writing Style rules above.
- [ ] Docs in `docs/` reflect the change if architecture, routing, or constraints shifted.
- [ ] `make lint-docs` passes if any docs, `AGENTS.md`, or `CLAUDE.md` were edited.

## See Also

- [architecture/tech-stack.md](architecture/tech-stack.md) -- versions and dependencies
- [architecture/directory-map.md](architecture/directory-map.md) -- where every file lives
- [INDEX.md](INDEX.md) -- task routing table
- [GLOSSARY.md](GLOSSARY.md) -- domain vocabulary
