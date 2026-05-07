# Directory Map

Where every piece of code lives in the BZOWL project.

## `src/`

### `src/Controller/` -- HTTP Controllers (7 files)

Thin controllers that delegate to services. Handle routing, request parsing, and response rendering.

- `DynamicPageController.php` -- static/dynamic CMS pages
- `LoginController.php` -- BZFlag forum authentication flow
- `MatchController.php` -- match CRUD and results
- `MessageController.php` -- private messaging
- `ServerController.php` -- BZFlag server listing
- `TeamController.php` -- team management, invitations, membership
- `UserController.php` -- user profiles and settings

### `src/Entity/` -- Doctrine Entities (10 files)

All entities use the `*Entity.php` suffix. Tables are prefixed with `bzowl_`.

- `MatchEntity.php`, `MatchResultEntity.php` -- matches and per-team results
- `MessageEntity.php`, `MessageRecipientEntity.php` -- private messaging
- `PathEntity.php` -- URL path/slug management
- `ServerEntity.php` -- BZFlag game servers
- `StaticPagesEntity.php` -- CMS content pages
- `TeamEntity.php`, `TeamInvitationEntity.php` -- teams and invitations
- `UserEntity.php` -- player accounts

### `src/Enum/` -- Enums (6 files)

- `InvitationStatusEnum.php` -- pending, accepted, declined, revoked
- `MessageFolderEnum.php` -- inbox, sent, trash
- `MessageStatusEnum.php` -- read, unread
- `PermissionEnum.php` -- granular permission definitions
- `ThemeEnum.php` -- UI theme options
- `UserStatusEnum.php` -- active, inactive, banned

### `src/Dto/` -- View Data DTOs (7 files)

Read-only data transfer objects passed from services to Twig templates.

- `MatchViewData.php`, `MatchResultViewData.php`
- `MessageViewData.php`, `MessageTeamViewData.php`
- `TeamViewData.php`, `TeamMemberViewData.php`
- `UserViewData.php`

### `src/Service/` -- Business Logic (8 files)

Final readonly service classes containing all business logic.

- `AvatarManager.php` -- avatar upload and storage via Flysystem
- `EloCalculator.php` -- Elo rating computation for teams
- `MatchService.php` -- match creation, editing, result recording
- `MessageService.php` -- private message sending and retrieval
- `ServerListService.php` -- BZFlag server list fetching
- `StaticPagesService.php` -- CMS page management
- `TeamService.php` -- team creation, membership, invitations
- `UserService.php` -- user profile and settings management

### `src/Repository/` -- Doctrine Repositories (10 files)

One repository per entity: `MatchRepository.php`, `MatchResultRepository.php`, `MessageRepository.php`, `MessageRecipientRepository.php`, `PathRepository.php`, `ServerRepository.php`, `StaticPagesRepository.php`, `TeamRepository.php`, `TeamInvitationRepository.php`, `UserRepository.php`.

### `src/Security/` -- Voters and Traits (6 voters + 2 traits)

Symfony security voters for authorization. Traits provide shared logic for admin and anonymous checks.

- **Voters:** `MatchVoter.php`, `MessageVoter.php`, `PermissionVoter.php`, `TeamInvitationVoter.php`, `TeamVoter.php`, `UserVoter.php`
- **Traits:** `AdminVoterTrait.php`, `AnonVoterTrait.php`

### `src/Form/Type/` -- Form Types (14 files)

Symfony form types with validation constraints at the infrastructure layer.

- **Match:** `MatchEditType.php`, `MatchDeleteType.php`, `MatchResultType.php`
- **Message:** `MessageEditType.php`
- **Server:** `ServerEditType.php`, `ServerDeleteType.php`
- **Team:** `TeamCreateType.php`, `TeamEditType.php`, `TeamDeleteType.php`, `TeamJoinType.php`, `TeamLeaveType.php`, `TeamReactivateType.php`
- **User:** `UserEditType.php`, `UserDeleteType.php`

### `src/Message/` -- Async Message DTOs (4 files)

- `AcceptTeamInvitationMessage.php`, `DeclineTeamInvitationMessage.php`
- `InviteUserToTeamMessage.php`, `RevokeTeamInvitationMessage.php`

### `src/MessageHandler/` -- Message Handlers (4 files)

One handler per message: `AcceptTeamInvitationMessageHandler.php`, `DeclineTeamInvitationMessageHandler.php`, `InviteUserToTeamMessageHandler.php`, `RevokeTeamInvitationMessageHandler.php`.

### `src/Event/` -- Domain Events (4 files)

- `TeamInvitationAcceptedEvent.php`, `TeamInvitationCreatedEvent.php`
- `TeamInvitationDeclinedEvent.php`, `TeamInvitationRevokedEvent.php`

### `src/Subscriber/` -- Event Subscribers (2 files)

- `TeamInvitationNotificationSubscriber.php` -- sends notifications on invitation events
- `ThemeSubscriber.php` -- applies user theme preference to responses

### `src/Integration/BZFlag/` -- External BZFlag Integration

Isolated from core logic per project constraints.

- `Bzbb/BzbbAuthenticator.php` -- BZFlag forum (BZBB) authentication
- `Bzbb/BzbbApiService.php` -- BZBB API client
- `Bzfutils.php` -- BZFlag utility functions

### Other `src/` Directories

- `src/Twig/Extension/` -- `AvatarExtension.php`, `CountryExtension.php`
- `src/Twig/ThemeExtension.php` -- theme-related Twig functions
- `src/Factory/` -- 7 Foundry factories for test data (one per major entity)
- `src/Story/` -- `DefaultUsersStory.php`, `DemoDataStory.php` (fixture stories)
- `src/DataFixtures/AppFixtures.php` -- database seed data
- `src/Command/MigrateV2Command.php` -- migration from legacy v2 database
- `src/EntityListener/TeamEntityListener.php` -- Doctrine lifecycle listener for teams

## `config/`

- `config/packages/` -- bundle configuration (24 YAML files including `doctrine.yaml`, `security.yaml`, `messenger.yaml`, `nelmio_security.yaml`, `asset_mapper.yaml`, `flysystem.yaml`)
- `config/routes/` -- route auto-discovery (`framework.yaml`, `security.yaml`, `web_profiler.yaml`)
- `config/services.yaml` -- DI container configuration, permission/role definitions
- `config/routes.yaml` -- top-level route imports
- `config/bundles.php` -- registered bundles

## `templates/`

- `templates/base.html.twig` -- master layout with CSP-compliant asset loading
- `templates/pages/` -- feature templates organized by domain: `team/`, `user/`, `match/`, `message/`, `server/`, `home.html.twig`, `static.html.twig`
- `templates/components/` -- reusable UI components (`theme_switcher.html.twig`)
- `templates/macros/` -- Twig macros (`menu.html.twig`)
- `templates/form/` -- custom form theme (`form_theme.html.twig`)
- `templates/bundles/TwigBundle/` -- error page overrides

## `assets/`

- `assets/app.js` -- JavaScript entry point
- `assets/stimulus_bootstrap.js` -- Stimulus loader
- `assets/controllers/` -- Stimulus controllers: `theme_controller.js`, `collection_controller.js`, `csrf_protection_controller.js`, `hello_controller.js`
- `assets/styles/app.scss` -- SCSS entry point
- `assets/styles/base/` -- reset, typography, variables
- `assets/styles/components/` -- reusable component styles
- `assets/styles/pages/` -- page-specific styles
- `assets/styles/themes/` -- theme variants (light/dark)
- `assets/styles/utilities/` -- utility classes

## `tests/`

- `tests/Security/` -- 6 voter tests (one per voter)
- `tests/Service/` -- `TeamServiceTest.php`
- `tests/MessageHandler/` -- 4 handler tests (one per handler)
- `tests/Subscriber/` -- `TeamInvitationNotificationSubscriberTest.php`
- `tests/EntityListener/` -- `TeamEntityListenerTest.php`
- `tests/Integration/BZFlag/Bzbb/` -- `BzbbAuthenticatorTest.php`
- `tests/Application/` -- `SmokeTest.php` (HTTP smoke tests)
- `tests/e2e/` -- Playwright browser tests (runs in Docker)

## See Also

- [docs/CONSTRAINTS.md](../CONSTRAINTS.md) -- project rules and prohibitions
- [docs/architecture/tech-stack.md](tech-stack.md) -- versions and dependencies
