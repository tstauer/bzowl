# Users Domain

## Overview

Users represent BZFlag players identified by their callsign (username). Authentication is
handled externally via the BZBB (BZFlag Bulletin Board) system -- there are no local passwords.
User accounts track permissions, team membership, and profile information.

## Key entities

### UserEntity (`src/Entity/UserEntity.php`, table: `bzowl_user`)

Implements `UserInterface` and `PasswordAuthenticatedUserInterface`.

| Field            | Type / Mapping                          | Notes                                       |
|------------------|-----------------------------------------|---------------------------------------------|
| id               | int, auto-generated                     | Primary key                                 |
| bzbbId           | string(50), nullable                    | External BZBB ID (`external_id` column)     |
| username         | string(180), unique                     | Player callsign                             |
| status           | UserStatusEnum                          | ACTIVE, LOGIN_DISABLED, DELETED             |
| team             | ManyToOne -> TeamEntity                 | Current team (null if teamless)             |
| location         | string(255), nullable                   |                                             |
| timezone         | string(50), nullable                    |                                             |
| description      | text, default ''                        | Profile bio                                 |
| adminComments    | text, default ''                        | Internal notes, restricted visibility       |
| avatarFilename   | string(255), nullable                   | Managed by AvatarManager                    |
| permissions      | JSON (private)                          | BZBB permission list                        |
| roles            | JSON (private)                          | Symfony roles                               |
| createdAt        | DateTimeImmutable                       | Set in constructor                          |
| lastLoginAt      | DateTimeImmutable, nullable             |                                             |

Key methods: `hasPermission(string)`, `hasRole(string)`, `isTeamOwner(TeamEntity)`, `isMember(TeamEntity)`.

### UserStatusEnum (`src/Enum/UserStatusEnum.php`)

- `ACTIVE` -- normal account
- `LOGIN_DISABLED` -- account suspended, cannot log in
- `DELETED` -- soft-deleted account

Each status maps to a required permission via `requiredPermission()`.

## Business rules

- Usernames (callsigns) must be unique.
- A user can belong to at most ONE team at a time (`team` is nullable ManyToOne).
- Passwords are not used for authentication; the field exists only to satisfy the Symfony interface.
- The `adminComments` field is only visible to users holding the `USER_ADMIN_COMMENTS` permission.
- Status transitions (enable, disable, delete) each require a specific permission from `UserStatusEnum::requiredPermission()`.

## Service layer

### UserService (`src/Service/UserService.php`)

- `getListViewData()` -- returns active users for list display
- `getViewData(UserEntity, bool)` -- builds profile view data; boolean controls admin comments visibility
- `updateUser(UserEntity $editor, UserEntity $data)` -- persists profile changes
- `deleteUser(UserEntity $editor, UserEntity $target)` -- handles user deletion

### AvatarManager (`src/Service/AvatarManager.php`)

- `uploadAvatar(UploadedFile, UserEntity|TeamEntity)` -- processes and stores avatar image
- `removeAvatar(UserEntity|TeamEntity)` -- deletes the avatar file and clears the filename

## Controller routes

### UserController (`src/Controller/UserController.php`)

| Route name          | Method   | Path                  | Permission            |
|---------------------|----------|-----------------------|-----------------------|
| app_user_list       | GET      | /users                | USER_VIEW             |
| app_user_show       | GET      | /users/{id}/show      | USER_VIEW (subject)   |
| app_user_edit       | GET/POST | /users/{id}/edit      | USER_EDIT (subject)   |
| app_user_delete     | GET/POST | /users/{id}/delete    | USER_DELETE (subject)  |
| app_user_invite     | POST     | /users/{id}/invite    | IS_AUTHENTICATED + TEAM_INVITE_CREATE |

The invite route dispatches an `InviteUserToTeamMessage` via Symfony Messenger for async processing.

## Voter rules

### UserVoter (`src/Security/UserVoter.php`)

Uses `AnonVoterTrait` (anonymous viewing) and `AdminVoterTrait` (admin bypass).

- **USER_VIEW**: granted if the user (or anon) holds the permission.
- **USER_EDIT / USER_DELETE**: owner can edit/delete their own profile; admins can edit/delete any user; otherwise denied.
- **Admins**: full bypass for all user operations via `AdminVoterTrait`.
- **USER_ADMIN_COMMENTS**: checked separately in the controller, not in the voter.

## Related files

- `src/Entity/UserEntity.php`
- `src/Enum/UserStatusEnum.php`
- `src/Enum/PermissionEnum.php` (USER_VIEW, USER_EDIT, USER_DELETE, USER_DISABLE, USER_ENABLE, USER_ADMIN_COMMENTS)
- `src/Service/UserService.php`
- `src/Service/AvatarManager.php`
- `src/Controller/UserController.php`
- `src/Security/UserVoter.php`
- `src/Repository/UserRepository.php`
- `src/Form/Type/UserEditType.php`
- `src/Form/Type/UserDeleteType.php`
- `src/Message/InviteUserToTeamMessage.php`

## See also

- [docs/domain/teams.md](teams.md) -- team membership and invitations
- [docs/domain/messaging.md](messaging.md) -- private messaging between users
- [docs/infrastructure/](../infrastructure/) -- authentication and security configuration
