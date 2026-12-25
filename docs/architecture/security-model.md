# Security Model

Authentication, authorization, roles, permissions, and voters in BZOWL.

## Authentication

BZOWL uses a custom authenticator that validates users against the BZFlag
community's external PhpBB forum. In dev/test a second, test-only
authenticator allows the Playwright E2E suite to log in as fixture personas.

### BzbbAuthenticator

- **Class:** `App\Integration\BZFlag\Bzbb\BzbbAuthenticator`
- **Extends:** `AbstractAuthenticator` (implements `AuthenticationEntryPointInterface`)
- **API service:** `BzbbApiService` makes HTTP calls to `https://my.bzflag.org/db/`
- **Passport:** `SelfValidatingPassport` with a `UserBadge` (no local password)

### After the login

The player is back where they wanted to be (the user, 2026-12-14): `App\Security\LoginReturn`.

- **A page that needs a login** comes back after it. `BzbbAuthenticator::start()` keeps its
  address and sends the visitor straight to the forum.
- **"Login" on any page** leads back to that page. `app_login` reads it from the `Referer`
  header, so no page carries an address of its own in the link, and a cached page can serve
  everyone. A browser that sends no `Referer` ends on the home page.

Only addresses of this website count, so no link from outside can choose where a login leads.
A refused frame (`Turbo-Frame` header) does not count either: a tab left open keeps loading its
parts after the session ended. The address is kept in the session and used once.

### TestLoginAuthenticator (dev/test only)

The BZBB flow cannot be automated in Playwright (external redirect, real
credentials), so E2E specs log in via `/login/test/{username}` as one of the
fixture personas (see `src/Story/DefaultUsersStory.php`). The login path is
fenced in three independent layers:

1. **Route loading** — the route is defined in
   `config/routes/test_login.yaml` under `when@dev` / `when@test`, so
   production does not even have it in its route table (router 404 before any
   application code runs).
2. **Runtime gate** — `TestLoginAuthenticator::supports()` only runs when the
   explicit `APP_TEST_LOGIN` flag is set (default `0` in `.env`, enabled in
   `.env.test` / `.env.docker`) **and** the kernel environment is dev or test;
   `prod` is rejected unconditionally, even if an operator sets the flag.
3. **No credentials** — the authenticator only resolves a fixture username
   through the user provider; unknown users fail authentication instead of
   being created, and every use is logged.

`tests/Application/TestLoginPageTest.php` pins both sides: the login works in
test env, and the route is absent from the production router.

### ServerTokenAuthenticator (match API)

Game servers are not people and do not log in. They call the match API
([infrastructure/match-api.md](../infrastructure/match-api.md)) with a token:

- **Class:** `App\Security\ServerTokenAuthenticator`, on its own firewall `api`
  (`^/api/`, stateless: no session, no cookie, no login redirect).
- **Header:** `Authorization: Bearer <token>`. Each game server has its own token
  (`src/Entity/ServerApiTokenEntity.php`); the website keeps only a SHA-256 hash of it
  (`src/Service/ServerApiTokenService.php`). 32 random bytes cannot be guessed, so a slow
  password hash would add nothing but time per request.
- **Every request of the firewall is checked**, whatever a controller forgets: the
  authenticator supports all of them, and a request without a valid token gets a JSON 401.
- **The user is a `MatchServerUser`**, not a `UserEntity`, with the single role
  `ROLE_MATCH_SERVER`. Voters and the match audit listener ask for a `UserEntity` and so
  see nobody: a game server gets none of the permissions people have.
- **Errors below `/api/` are JSON**, never an HTML error page
  (`src/Subscriber/MatchApiSubscriber.php`).

Tokens are issued and revoked with the console command `app:server:token` for now. A page
for league admins is planned.

### User Provider

Entity-based provider configured in `config/packages/security.yaml`:

```yaml
providers:
    app_user_provider:
        entity:
            class: App\Entity\UserEntity
            property: username
```

### Firewall

The `main` firewall uses lazy session-based authentication. The `dev` firewall
excludes profiler, web debug toolbar, and static assets from security.

```yaml
firewalls:
    api:
        pattern: ^/api/
        stateless: true
        provider: app_user_provider
        custom_authenticator:
            - App\Security\ServerTokenAuthenticator
    main:
        lazy: true
        provider: app_user_provider
        custom_authenticator:
            - App\Integration\BZFlag\Bzbb\BzbbAuthenticator
            - App\Security\TestLoginAuthenticator # dev/test only, see above
```

## Roles

Roles are mapped from BZFlag PhpBB groups via `$groupConfiguration` in
`config/services.yaml`. When a user authenticates, their PhpBB group
memberships determine which roles they receive.

| Role              | PhpBB Group          | Access Level                                    |
|-------------------|----------------------|-------------------------------------------------|
| `ROLE_ADMIN`      | GU-LEAGUE.ADMINS     | Full access to everything                       |
| `ROLE_REFEREE`    | GU-LEAGUE.REFEREES   | Create/edit matches; inherits USER permissions   |
| `ROLE_USER`       | (base authenticated)  | Standard authenticated user                     |
| `ROLE_VERIFIED`   | VERIFIED             | Verified league player                          |
| Anonymous         | (none)               | Read-only: MATCH_VIEW, TEAM_VIEW, USER_VIEW     |
| `ROLE_MATCH_SERVER` | (none; a server token) | A game server on the match API. Never a person. |

## Permission System

### PermissionEnum

All permissions are defined in `src/Enum/PermissionEnum.php` as a backed string
enum. Categories:

| Category           | Permissions                                                            |
|--------------------|------------------------------------------------------------------------|
| **Server**         | `SERVER_ADD`, `SERVER_DELETE`, `SERVER_EDIT`, `SERVER_VIEW`             |
| **Team**           | `TEAM_VIEW`, `TEAM_CREATE`, `TEAM_JOIN`, `TEAM_LEAVE`,                 |
|                    | `TEAM_REACTIVATE`                                                      |
| **Team (captain)** | `TEAM_CAPTAIN_EDIT`, `TEAM_CAPTAIN_DEACTIVATE`, `TEAM_CAPTAIN_DELETE`, |
|                    | `TEAM_CAPTAIN_REMOVE_MEMBER` -- only on the team the user captains     |
| **Team (any)**     | `TEAM_ANY_EDIT`, `TEAM_ANY_DEACTIVATE`, `TEAM_ANY_DELETE` -- on every  |
|                    | team                                                                   |
| **Team Invitation**| `TEAM_INVITE_CREATE`, `TEAM_INVITATION_VIEW`,                          |
|                    | `TEAM_INVITATION_ACCEPT`, `TEAM_INVITATION_DECLINE`,                   |
|                    | `TEAM_INVITATION_REVOKE`                                               |
| **User**           | `USER_VIEW`, `USER_EDIT`, `USER_RENAME`, `USER_ADMIN_COMMENTS`,        |
|                    | `USER_DELETE`, `USER_DISABLE`, `USER_ENABLE` -- no group holds         |
|                    | `USER_RENAME`, so only admins change a username                        |
| **Match**          | `MATCH_VIEW`, `MATCH_CREATE`, `MATCH_EDIT`, `MATCH_DELETE`             |
| **Message**        | `MESSAGE_VIEW`, `MESSAGE_CREATE`, `MESSAGE_DELETE`                     |
| **CMS**            | `EDIT_STATIC_PAGES`                                                    |

### Storage

Permissions are stored as a JSON array on `UserEntity.permissions`. The
`UserEntity::hasPermission()` method checks membership in this array.

### Anonymous Permissions

Anonymous (unauthenticated) users receive a fixed set of permissions injected
via `$anonPermissions` in `config/services.yaml`:

```yaml
$anonPermissions:
    - !php/enum App\Enum\PermissionEnum::MATCH_VIEW->value
    - !php/enum App\Enum\PermissionEnum::TEAM_VIEW->value
    - !php/enum App\Enum\PermissionEnum::USER_VIEW->value
```

## Voters

All voters live in `src/Security/`. Each extends Symfony's `Voter` base class
and implements `supports()` + `voteOnAttribute()`.

### Entity Voters (require a subject)

| Voter                    | Subject              | Key Behavior                                        |
|--------------------------|----------------------|-----------------------------------------------------|
| `TeamVoter`              | `TeamEntity`         | Ownership checks, join/leave logic, invitation perms |
| `UserVoter`              | `UserEntity`         | Profile edit/view, disable/enable                    |
| `MatchVoter`             | `MatchEntity`        | Match CRUD access                                    |
| `MessageVoter`           | `MessageEntity`      | Sender/recipient checks; admins cannot read others'  |
|                          |                      | private messages                                     |
| `TeamInvitationVoter`    | `TeamInvitationEntity` | Accept, decline, revoke invitation access; only the invited player answers, admins included |

### General Voter (no subject)

| Voter              | Purpose                                                          |
|--------------------|------------------------------------------------------------------|
| `PermissionVoter`  | Checks permissions that are not tied to a specific entity        |

### Shared Traits

- **`AdminVoterTrait`** -- Provides `isAdmin()` which checks if the user holds
  `ROLE_ADMIN`. Used by entity voters to grant automatic access to admins, except
  where a choice is the user's own: joining and leaving a team (`TeamVoter`) and
  accepting or declining an invitation (`TeamInvitationVoter`).
- **`AnonVoterTrait`** -- Provides `hasPermission()` which checks the
  `$anonPermissions` array for anonymous users and delegates to
  `UserEntity::hasPermission()` for authenticated users.

### MessageVoter: Privacy Boundary

The `MessageVoter` deliberately does **not** use `AdminVoterTrait`. Admins
cannot read other users' private messages. Access is restricted to the message
sender and recipients only.

## CSRF Protection

Every form that changes something is checked against cross-site request
forgery with Symfony's stateless tokens (`config/packages/csrf.yaml`): the
server checks that the post comes from this site. Posts that are not forms
have their own checks: the presence ping (`src/Controller/PresenceController.php`)
and the match API below `/api/` (a token per game server).

- Form types in `src/Form/Type/` do this on their own, with the token id `submit`.
- A hand-written `<form method="post">` needs two parts:
  - In the template: `<input type="hidden" name="_token" value="{{ csrf_token('submit') }}" data-controller="csrf-protection">`.
    The `data-controller` loads `assets/controllers/csrf_protection_controller.js`,
    which adds a cookie to the post and, when Turbo sends it, a header (checked
    because of `check_header` in `config/packages/ux_turbo.yaml`). Once one form
    in the session sent them, Symfony refuses every later post without them.
  - On the action: `#[IsCsrfTokenValid('submit')]`.
- A refused token answers 403 (`src/Subscriber/InvalidCsrfTokenSubscriber.php`).
  Symfony's own answer would send a logged-in player to the external login.
- In a page test, a post from another website carries the header
  `HTTP_SEC_FETCH_SITE: cross-site`. A foreign `Origin` alone is not enough,
  because the test client adds a `Referer` from this site. Example:
  `tests/Application/TeamInvitationActionPageTest.php`.

## Content Security Policy

Nelmio Security Bundle enforces a strict CSP. Key constraints:

- No inline CSS (`style` attributes or `<style>` blocks)
- No inline JavaScript (`onclick`, `<script>` blocks without nonce)
- All styles must come from approved sources
- A script runs only with the nonce of the page, or when such a script loads it
  (`'strict-dynamic'`). Browsers then ignore `'self'` for scripts, so every script tag
  needs `csp_nonce('script')`. The import map needs this: its entry for an imported
  stylesheet is an empty `data:` script, and one blocked import stops all scripts.

This is configured in `config/packages/nelmio_security.yaml`. In development, the
profiler loosens the policy, so check a change to it in prod mode too.
`tests/Application/ContentSecurityPolicyTest.php` tests the live policy.

## Key Files

| Purpose                | Path                                                              |
|------------------------|-------------------------------------------------------------------|
| Authenticator          | `src/Integration/BZFlag/Bzbb/BzbbAuthenticator.php`              |
| Test-only login        | `src/Security/TestLoginAuthenticator.php` + `config/routes/test_login.yaml` |
| Match API login        | `src/Security/ServerTokenAuthenticator.php`, `src/Security/MatchServerUser.php` |
| Match API tokens       | `src/Service/ServerApiTokenService.php`, `src/Command/ServerTokenCommand.php` |
| Test login route holder| `src/Controller/TestLoginController.php`                          |
| API service            | `src/Integration/BZFlag/Bzbb/BzbbApiService.php`                 |
| Permission enum        | `src/Enum/PermissionEnum.php`                                     |
| Security config        | `config/packages/security.yaml`                                   |
| CSRF                   | `config/packages/csrf.yaml`, `config/packages/ux_turbo.yaml`, `src/Subscriber/InvalidCsrfTokenSubscriber.php` |
| Group/perm bindings    | `config/services.yaml` (`$groupConfiguration`, `$anonPermissions`)|
| All voters             | `src/Security/*.php`                                              |

## See Also

- [Request Lifecycle](request-lifecycle.md) -- How voters are invoked during a request
- [Async Messaging](async-messaging.md) -- Authorization in the context of message handlers
