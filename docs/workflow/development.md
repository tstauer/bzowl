# Workflow & Agentic Development

## 1. Docker & Environment
The project uses a `Makefile` to simplify common Docker Compose commands.
*   `make up` / `make down`: Start or stop the project containers.
*   `make install`: Runs `composer install` inside the PHP container.
*   `make php-shell`: Opens a bash shell in the PHP container.

## 2. Testing Requirements
*   **Command:** `make run-tests` runs both the PHPUnit and Playwright E2E test suites sequentially.
*   **Rule:** Tests MUST be run after any code modifications.
*   **New Features:** Require corresponding PHPUnit tests in the `tests/` directory. Playwright tests in `tests/e2e/` should be added if UI is visually affected.

## 3. Frontend Constraints
*   The project uses **Symfony AssetMapper**, Stimulus, SCSS, and modern Symfony UX.
*   Do **NOT** suggest or configure Webpack Encore, Node.js, or npm/Yarn dependencies for the core application.
*   **Exception:** Node.js and npm are strictly permitted *only* for the isolated E2E testing container (`playwright`), which runs entirely separate from the PHP backend.
*   **Asset Compilation:** After making changes in the `assets/` folder (such as modifying SCSS files), you must run `make install` to ensure the assets are compiled and correctly served.

