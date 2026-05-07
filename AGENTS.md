# AI Agent Guidelines for BZOWL

**CRITICAL:** Do NOT modify the legacy code in the `web/` folder unless explicitly instructed. All new development takes place in the modern Symfony implementation (`src/`).

---

## Documentation

All project documentation is in [`docs/INDEX.md`](docs/INDEX.md). Start there.

- **Before any task:** Read [`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md) for global rules and prohibitions.
- **Find the right doc:** Use the task routing table in [`docs/INDEX.md`](docs/INDEX.md) to identify which files to read.

| File | Purpose |
|------|---------|
| [`docs/INDEX.md`](docs/INDEX.md) | **Start here.** Task routing table — maps your intent to the right doc files |
| [`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md) | **Read for every task.** Guardrails, prohibitions, code standards |
| `docs/architecture/` | Tech stack, directory map, request flow, security, database, async |
| `docs/domain/` | Users, teams, matches, servers, messaging, static pages |
| `docs/patterns/` | Step-by-step how-to recipes for adding entities, controllers, voters, etc. |
| `docs/infrastructure/` | Docker, frontend, BZFlag integration, file storage, testing, fixtures |

---

## General Agent Instructions

1. **Gather Context:** Read the specific `docs/` file for your task *before* writing any code. All rules, patterns, and conventions are documented there.
2. **Isolate External Dependencies:** External integrations MUST reside in `src/Integration/` (e.g., `src/Integration/BZFlag/`). New application code should depend on application-owned interfaces rather than integration classes directly. Existing direct BZFlag imports are technical debt, not a pattern to copy.
3. **Proactive Testing:** Run `make run-tests` and fix failures autonomously. Never submit broken builds.
4. **Match the Style:** Follow the existing codebase style (indentation, naming, `declare(strict_types=1);` in every PHP file).
5. **Propose Options:** For changes that affect architecture, security, or database schema, propose 2-3 approaches to the user before writing code. Examples: adding a new entity with non-obvious relationships, changing the authentication flow, introducing a new external integration.
