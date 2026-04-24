# Architecture & Design Principles

## 1. Technology Stack
*   **PHP:** 8.4+ (strict typing enforced via `declare(strict_types=1);`)
*   **Framework:** Symfony 7.4
*   **Database:** Doctrine ORM / DBAL
*   **Frontend:** Twig, Symfony AssetMapper, Stimulus, SCSS (via `symfonycasts/sass-bundle`), Symfony UX (Turbo, Icons)
*   **Testing:** PHPUnit

## 2. Architecture Guidelines

The modern rewrite uses a standard Symfony directory structure for the core application, but enforces isolation for external dependencies.

### 2.1. Core Application
*   Core application code uses the standard Symfony directory structure (e.g., `src/Entity/`, `src/Controller/`, `src/Repository/`).
*   Strict DDD isolation (e.g., `src/Domain/`, or bounded contexts) is **not** required for internal application code.
*   **Rich Models:** Entities should try to protect their invariants where practical. Use descriptive methods expressing business intent (e.g., `deactivate()` instead of `setStatus('inactive')`).

### 2.2. External Integrations
To avoid context pollution, external systems must NOT leak into the core application layer.
*   **Dedicated Folders:** External dependencies (e.g., BZFlag game server integrations, PhpBB authentication) must reside in their own dedicated boundaries, such as `src/Integration/BZFlag/` or `src/Integration/BZFlag/Bzbb/`.
*   **Dependency Inversion:** Use interfaces to decouple the core application from the concrete implementations in the integration layers.

### 2.3. Structural Guidelines
*   **Legacy Code:** The `web/` directory contains the legacy implementation and must **NOT** be modified unless explicitly instructed.
*   **Controllers:** Keep controllers thin. Delegate business logic to the Application layer (Use Cases or Command/Query handlers).
*   **Forms:** Use Symfony Form Types for request validation and data mapping at the Infrastructure layer.
*   **Modern PHP:** Utilize constructor property promotion, readonly properties/classes, typed properties, match expressions, and enum classes where appropriate.
*   **Error Handling:** Use custom domain exceptions within the Domain layer. Inject `Psr\Log\LoggerInterface` in the Application/Infrastructure layers for logging critical failures.
