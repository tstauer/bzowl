# Security & Authentication

## 1. Authentication
*   Authentication is handled via external BZFlag PhpBB groups.
*   The logic and adapters for this external dependency should be isolated in `src/Integration/BZFlag/Bzbb/` (or similar), strictly adhering to the Ports and Adapters pattern.

## 2. Authorization & Roles
The application uses role- and permission-based access control configured in `config/services.yaml`.

*   **User (Verified Player):** `ROLE_USER` / `VERIFIED`
    *   Can view public entities (Matches, Teams, Servers, Users).
    *   Can create, edit, join, leave, and manage teams (including invitations).
    *   Can use the messaging system.
*   **Referee:** `ROLE_REFEREE` / `GU-LEAGUE.REFEREES`
    *   Inherits User permissions.
    *   Authority over matches (create matches, enter results manually).
*   **Administrator:** `ROLE_ADMIN` / `GU-LEAGUE.ADMINS`
    *   Full access to manage servers, users, teams, matches, and messages.
    *   Manages static pages and news.
*   **Anonymous (Guest):** Unauthenticated users have limited read-only access.

## 3. Granular Access Control
*   Use Symfony Security Voters (e.g., `TeamVoter`, `MatchVoter`) to enforce entity-level access (e.g., editing specific teams or matches).
*   Use PHP 8/Symfony 7 attributes for routing and security (`#[CurrentUser]`, `#[IsGranted]`).
*   **Privacy Rules:** The messaging system explicitly restricts Admin read access to private messages between other users.

## 4. Content Security Policy (CSP)
*   The application enforces a strict Content Security Policy.
*   Inline CSS (`style="..."`) attributes and inline `<script>` blocks are strictly prohibited and will be blocked by the browser. All styling must be done using SCSS classes.
