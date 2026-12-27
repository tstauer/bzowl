# Directory Map

Where code belongs in the BZOWL project.

This file is a routing map, not a substitute for checking the live tree. Before citing an
exact file, class, or count, verify it with `ls` or `rg`.

## `src/`

### `src/Controller/` -- HTTP Controllers

Thin controllers that delegate to services. Handle routing, request parsing, and response rendering.

- `DynamicPageController.php` -- static/dynamic CMS pages
- `LoginController.php` -- BZFlag forum authentication flow
- `MatchController.php` -- match CRUD and results
- `MatchApiController.php` -- match API for game servers (JSON)
- `MessageController.php` -- private messaging
- `UnreadMessagesController.php` -- the unread count for the header (JSON)
- `ServerController.php` -- BZFlag server listing
- `TeamController.php` -- team management, invitations, membership
- `UserController.php` -- user profiles and settings

### `src/Entity/` -- Doctrine Entities

All entities use the `*Entity.php` suffix. Tables are prefixed with `bzowl_`.

- `MatchEntity.php`, `MatchResultEntity.php` -- matches and per-team results
- `MatchReportEntity.php` -- receipt of a match a game server reported
- `MessageEntity.php`, `MessageRecipientEntity.php` -- private messaging
- `PathEntity.php` -- URL path/slug management
- `ServerEntity.php` -- BZFlag game servers
- `ServerApiTokenEntity.php` -- match API token of a game server
- `StaticPagesEntity.php`, `StaticPageVersionEntity.php` -- the league's own pages and their versions
- `TeamEntity.php`, `TeamInvitationEntity.php` -- teams and invitations
- `UserEntity.php` -- player accounts

### `src/Enum/` -- Enums

- `InvitationStatusEnum.php` -- pending, accepted, declined, revoked
- `MatchOutcomeEnum.php` -- win/draw/loss with the pairwise ELO score rule
- `MessageFolderEnum.php` -- inbox, outbox
- `MessageStatusEnum.php` -- read, unread
- `PermissionEnum.php` -- granular permission definitions
- `ThemeEnum.php` -- UI theme options
- `UserStatusEnum.php` -- active, login disabled, deleted

### `src/Dto/` -- View Data DTOs

Read-only data transfer objects passed from services to Twig templates.

- `ListPageViewData.php`, `PaginationViewData.php` -- one page of a paginated list
- `MatchViewData.php`, `MatchResultViewData.php`
- `MessageViewData.php`, `MessageTeamViewData.php`
- `TeamViewData.php`, `TeamMemberViewData.php`
- `UserViewData.php`
- `MatchApi/` -- checked request data of the match API (`LineupData.php`, `ReportData.php`, …); not view data

### `src/Service/` -- Business Logic

Final readonly service classes containing all business logic.

- `AvatarManager.php` -- avatar upload and storage via Flysystem
- `EloCalculator.php` -- Elo rating computation for teams
- `EloParameters.php` -- league rule parameters for the ELO system (container-wired)
- `MatchRanking.php` -- single source of truth for rank/draw/winner rules
- `ListPaginator.php` -- the shared paginator behind the lists the database sorts (not the player list)
- `MatchService.php` -- match creation, editing, result recording
- `MatchApiRequestParser.php`, `MatchLineupService.php`, `MatchReportService.php`, `MatchApiRules.php`, `MatchApiTeams.php` -- match API for game servers
- `ServerApiTokenService.php` -- issues, checks, and revokes match API tokens
- `MessageService.php` -- private message sending and retrieval
- `ServerListService.php` -- BZFlag server list fetching
- `StaticPagesService.php`, `StaticPageAddressChecker.php`, `StaticPageRenderer.php` -- the league's own pages: finding, saving with versions, free addresses, Markdown
- `DroppedPictureFinder.php` -- names the pictures a preview does not show
- `TeamDescriptionRenderer.php` -- a team description as its page shows it (Markdown, sanitized), for saving and the Edit preview
- `TeamService.php` -- team creation, membership, invitations
- `UserService.php` -- user profile and settings management

### `src/Repository/` -- Doctrine Repositories

One repository per entity: `MatchRepository.php`, `MatchResultRepository.php`, `MessageRepository.php`, `MessageRecipientRepository.php`, `PathRepository.php`, `ServerRepository.php`, `StaticPagesRepository.php`, `StaticPageVersionRepository.php`, `TeamRepository.php`, `TeamInvitationRepository.php`, `UserRepository.php`.

### `src/Security/` -- Voters and Traits

Symfony security voters for authorization. Traits provide shared logic for admin and anonymous checks.

- **Voters:** `MatchVoter.php`, `MessageVoter.php`, `PermissionVoter.php`, `TeamInvitationVoter.php`, `TeamVoter.php`, `UserVoter.php`
- **Traits:** `AdminVoterTrait.php`, `AnonVoterTrait.php`
- **Match API:** `ServerTokenAuthenticator.php`, `MatchServerUser.php`

### `src/Form/Type/` -- Form Types

Symfony form types with validation constraints at the infrastructure layer.

- **Match:** `MatchEditType.php`, `MatchDeleteType.php`, `MatchResultType.php`, `TeamColorType.php`, `PlayerAutocompleteType.php`
- **Message:** `MessageEditType.php`
- **Server:** `ServerEditType.php`, `ServerDeleteType.php`
- **Team:** `TeamCreateType.php`, `TeamEditType.php`, `TeamJoiningType.php`, `TeamDeleteType.php`, `TeamJoinType.php`, `TeamLeaveType.php`, `TeamReactivateCaptainType.php`, `TeamlessPlayerAutocompleteType.php`
- **User:** `UserEditType.php`, `UserDeleteType.php`

### `src/Message/` -- Async Message DTOs

- `AcceptTeamInvitationMessage.php`, `DeclineTeamInvitationMessage.php`
- `InviteUserToTeamMessage.php`, `RevokeTeamInvitationMessage.php`

### `src/MessageHandler/` -- Message Handlers

One handler per message: `AcceptTeamInvitationMessageHandler.php`, `DeclineTeamInvitationMessageHandler.php`, `InviteUserToTeamMessageHandler.php`, `RevokeTeamInvitationMessageHandler.php`.

### `src/Event/` -- Domain Events

- `TeamInvitationAcceptedEvent.php`, `TeamInvitationCreatedEvent.php`
- `TeamInvitationDeclinedEvent.php`, `TeamInvitationRevokedEvent.php`

### `src/Subscriber/` -- Event Subscribers

- `TeamInvitationNotificationSubscriber.php` -- sends notifications on invitation events
- `ThemeSubscriber.php` -- applies user theme preference to responses
- `MatchApiSubscriber.php` -- JSON for every error below `/api/`, and no caching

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
- `src/Command/MaintenanceCommand.php` -- `app:maintenance`, the regular upkeep
- `src/Command/ImportBzionCommand.php` -- `app:import:bzion`, takes over the data of a bzion database
- `src/Command/ImportBzOwlCommand.php` -- `app:import:bz-owl`, takes over the data of a bz-owl database
- `src/Command/ServerTokenCommand.php` -- `app:server:token`, issues or revokes a match API token
- `src/Exception/MatchApiException.php` -- a request the match API refuses, with its code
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
- `assets/player_change.js` -- drops what the browser keeps of a player after a logout
- `assets/controllers/` -- Stimulus controllers: `theme_controller.js`, `collection_controller.js`, `csrf_protection_controller.js`, `hello_controller.js`
- `assets/styles/app.scss` -- SCSS entry point
- `assets/styles/base/` -- reset, typography, variables
- `assets/styles/components/` -- reusable component styles
- `assets/styles/pages/` -- page-specific styles
- `assets/styles/themes/` -- theme variants (light/dark)
- `assets/styles/utilities/` -- utility classes
- `assets/fonts/` -- self-hosted fonts (Atkinson Hyperlegible, used by the `daylight` theme)

## `design/`

Reference mockup of the adopted Daylight design system (target state, not app code).
Rules: [design/daylight.md](../design/daylight.md).

- `design/_tools/` -- generator (`build.py`), demo data, shared mockup CSS, Playwright shots
- `design/daylight/` -- `system.json`, `css/system.css`, README (decision log), REVIEW;
  pages, specimen, fonts, and shots are generated and git-ignored

## `tests/`

- `tests/Security/` -- voter tests
- `tests/Service/` -- service tests (`EloCalculatorTest.php`, `MatchRankingTest.php`, `MatchServiceTest.php`, …)
- `tests/Enum/` -- enum tests
- `tests/Repository/` -- DB-backed repository tests (transaction rollback per test)
- `tests/MessageHandler/` -- async message handler tests
- `tests/Subscriber/` -- `TeamInvitationNotificationSubscriberTest.php`
- `tests/EntityListener/` -- `TeamEntityListenerTest.php`
- `tests/Integration/BZFlag/Bzbb/` -- `BzbbAuthenticatorTest.php`
- `tests/Application/` -- `SmokeTest.php` (HTTP smoke tests), page tests, and the match API tests (`MatchApiReportTest.php`, …)
- `tests/Command/` -- console command tests
- `tests/fixtures/match-api/` -- example requests of the match API, the contract a plugin is tested against
- `tests/e2e/` -- Playwright browser tests (runs in Docker)

## See Also

- [docs/CONSTRAINTS.md](../CONSTRAINTS.md) -- project rules and prohibitions
- [docs/architecture/tech-stack.md](tech-stack.md) -- versions and dependencies
