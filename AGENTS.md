# AI Agent Guidelines for BZOWL

Welcome! This file contains guidelines for AI agents and LLM-powered coding assistants working on the BZOWL project. Following these instructions ensures consistency, reliability, and adherence to the project's architectural decisions.

## 🏗️ Project Context & Architecture

This project is currently undergoing a modernization rewrite:
- **The Old Codebase:** Resides in the `web/` directory. This is the legacy implementation.
- **The Modern Rewrite:** Resides in the `src/` (and standard Symfony directories like `templates/`, `assets/`, etc.). This is a modern Symfony application.

**⚠️ CRITICAL RULE:** Do NOT modify the legacy code in the `web/` folder unless explicitly instructed to do so by the user. All new development, feature additions, and refactorings must take place in the modern Symfony implementation.

## 🛠️ Technology Stack

When writing or modifying code in the modern implementation, adhere to the following stack:
- **PHP:** 8.4+
- **Framework:** Symfony 7.4
- **ORM/Database:** Doctrine ORM / DBAL
- **Templating:** Twig
- **Frontend:** Symfony AssetMapper, Stimulus, Symfony UX (Turbo, Icons), SCSS (Sass Bundle)
- **Testing:** PHPUnit

## 📝 Coding Standards & Best Practices

When generating, refactoring, or reviewing code for this project, please adhere to the following principles:

### 1. Symfony Best Practices
- Use modern Symfony 7 attributes for routing, dependency injection, and security (e.g., `#[Route]`, `#[Autoconfigure]`, `#[CurrentUser]`, `#[IsGranted]`).
- Keep controllers thin. Delegate business logic to appropriately scoped Services.
- Use Form Types for the request validation and data mapping where appropriate.
- Prefer constructor property promotion and readonly properties/classes where applicable.
- **Error Handling:** Use custom domain exceptions when possible. Inject `Psr\Log\LoggerInterface` to log critical failures or state changes rather than failing silently.

### 2. PHP 8.4 Features
- Take advantage of modern PHP features such as typed properties, union/intersection types, match expressions, enum classes, and nullsafe operators.
- Always use strict typing (`declare(strict_types=1);`) in new PHP files.

### 3. Frontend & Assets
- The project utilizes **Symfony AssetMapper**, Stimulus, and modern Symfony UX. Do not suggest or configure Webpack Encore, Node.js, or npm/Yarn dependencies unless the user explicitly requests it.
- Place JavaScript logic in Stimulus controllers.
- Write styles in SCSS (managed via `symfonycasts/sass-bundle`).

### 4. Testing
- **After ANY modifications (by an AGENT, but also by humans) the tests should be run.** Agents should actively run `make run-tests` after their changes.
- Always verify that existing tests pass before submitting changes.
- When adding new features or modifying existing logic in the Symfony app, write or update corresponding PHPUnit tests in the `tests/` directory.

### 5. Workflow & Makefile
- The project uses a `Makefile` to simplify common Docker Compose commands. Agents should use these commands when interacting with the project:
  - `make up` / `make down`: Start or stop the project containers.
  - `make install`: Runs `composer install` inside the PHP container. **Agents should run `make install` after AI changes**, especially if new dependencies or configuration files are generated, to ensure the environment is up-to-date before running tests.
  - `make run-tests`: Runs the PHPUnit test suite.
  - `make php-shell`: Opens a bash shell in the PHP container.

## 🤖 General Agent Instructions

1. **Think Before You Code:** Always analyze the file structure, the provided context, and existing patterns before making changes.
2. **Match the Style:** If style rules aren't explicitly provided, strictly follow the code style of the existing codebase (indentation, naming, import order, file layout).
3. **Be Minimal & Precise:** Do not modify files unnecessarily. Keep your changes focused strictly on the user's request.
4. **Ask for Clarification:** If you encounter an edge case or if the user's instructions regarding the `web/` directory versus the modern Symfony implementation are ambiguous, pause and ask for clarification before proceeding.
5. **Propose Options for Architectural Decisions:** When faced with a task that requires a new architectural pattern, a structural decision, or a significant deviation from existing code, **DO NOT** implement the first solution that comes to mind. Instead, you MUST:
   - Come up with several approaches for solving the problem.
   - Rate each approach according to Symfony and industry best practices.
   - Always include the "Industry Standard" approach, if one exists.
   - Present these options to the user and wait for them to choose the approach they like best before writing any code.
