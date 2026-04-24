# Workflow & Agentic Development

## 1. Docker & Environment
The project uses a `Makefile` to simplify common Docker Compose commands.
*   `make up` / `make down`: Start or stop the project containers.
*   `make install`: Runs `composer install` inside the PHP container.
*   `make php-shell`: Opens a bash shell in the PHP container.

## 2. Testing Requirements
*   **Command:** `make run-tests` runs the PHPUnit test suite.
*   **Rule:** Tests MUST be run after any code modifications.
*   **New Features:** Require corresponding PHPUnit tests in the `tests/` directory.

## 3. Frontend Constraints
*   The project uses **Symfony AssetMapper**, Stimulus, SCSS, and modern Symfony UX.
*   Do **NOT** suggest or configure Webpack Encore, Node.js, or npm/Yarn dependencies unless explicitly requested.

## 4. Agentic AI Autonomy Rules
*   **Self-Correction:** Agents should proactively run `make run-tests` and fix test failures, compilation errors, and strictly typed issues autonomously without waiting for the user to prompt them.
*   **Context Gathering:** Agents must use specialized search and structure-analysis tools before writing code. Read only the granular documentation files relevant to the current task to avoid context pollution.
*   **Planning:** For complex tasks, formulate an internal step-by-step plan and use status update tools rather than outputting massive blocks of code blindly.
*   **Validate Human Input:** Agents must not blindly execute instructions if they contradict architectural guidelines (e.g., folder isolation rules for external dependencies) or introduce security vulnerabilities. If a human request violates best practices, the agent must flag the violation and propose a compliant alternative.
