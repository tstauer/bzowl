# AI Agent Guidelines for BZOWL

**CRITICAL:** Do NOT modify the legacy code in the `web/` folder or the legacy docs in the `Documentation/` folder (both are bz-owl heritage). All new development takes place in the modern Symfony implementation (`src/`), and all active documentation lives in `docs/` (lowercase).

> `docs/` vs `Documentation/`: the lowercase `docs/` is the source of truth for agents. The capitalized `Documentation/` contains `INSTALL`, `DEVINFO`, and `TODO` files for the legacy app from the pre-Symfony era — never edit, never cite as guidance. (The legacy release notes have been promoted to `CHANGELOG.md` at the repo root — that file *is* active.)

---

## Documentation

All project documentation is in [`docs/INDEX.md`](docs/INDEX.md). Start there.

- **Before any task:** Read [`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md) for global rules and prohibitions.
- **Find the right doc:** Use the task routing table in [`docs/INDEX.md`](docs/INDEX.md) to identify which files to read.
- **Unfamiliar term?** Check [`docs/GLOSSARY.md`](docs/GLOSSARY.md) for BZFlag/BZBB/ELO and project-specific vocabulary.

| File | Purpose |
|------|---------|
| [`docs/INDEX.md`](docs/INDEX.md) | **Start here.** Task routing table — maps your intent to the right doc files |
| [`docs/CONSTRAINTS.md`](docs/CONSTRAINTS.md) | **Read for every task.** Guardrails, prohibitions, code standards |
| [`docs/GLOSSARY.md`](docs/GLOSSARY.md) | Domain vocabulary (BZFlag, BZBB, ELO, voter, story, etc.) |
| `docs/architecture/` | Tech stack, directory map, request flow, security, database, async |
| `docs/domain/` | Users, teams, matches, servers, messaging, static pages |
| `docs/patterns/` | Step-by-step how-to recipes for adding entities, controllers, voters, etc. |
| `docs/infrastructure/` | Docker, frontend, BZFlag integration, file storage, testing, fixtures |
| `docs/operations/` | Operator-facing deployment notes; never run production-impacting commands without explicit user approval |

---

## General Agent Instructions

1. **Gather Context:** Read the specific `docs/` file for your task *before* writing any code. All rules, patterns, and conventions are documented there.
2. **Isolate External Dependencies:** External integrations MUST reside in `src/Integration/` (e.g., `src/Integration/BZFlag/`). New application code should depend on application-owned interfaces rather than integration classes directly. Existing direct BZFlag imports are technical debt, not a pattern to copy.
3. **Proactive Testing:** Run `make run-tests` and fix failures autonomously. Never submit broken builds.
4. **Match the Style:** Follow the existing codebase style (indentation, naming, `declare(strict_types=1);` in every PHP file).
5. **Propose Options:** For changes that affect architecture, security, or database schema, propose 2-3 approaches to the user before writing code. Examples: adding a new entity with non-obvious relationships, changing the authentication flow, introducing a new external integration.
6. **Keep Context Small:** Read only the docs routed by `docs/INDEX.md` plus directly related source files. Prefer `rg`, `ls`, and targeted file reads over loading broad directory trees or large generated files.
7. **Keep Docs Fresh:** After editing anything in `docs/`, `AGENTS.md`, or `CLAUDE.md`, run `make lint-docs` — it verifies that cited paths and markdown links still exist and that every doc is routed from `docs/INDEX.md`.
