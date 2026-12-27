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
| location         | string(255), nullable                   | Old free text; no longer shown or edited. Kept until unmatched values are reviewed |
| country          | char(2), nullable                       | ISO code, e.g. `DK`; NULL is "Here be dragons" (`player.label.no_country`) |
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
- `LOGIN_DISABLED` -- account suspended
- `DELETED` -- soft-deleted account, see "Deleting a player"

A login brings a `DELETED` account back; `LOGIN_DISABLED` refuses it (`BzbbAuthenticator`). When the status changes, whoever is
signed in is signed out with their next request: `UserEntity::isEqualTo()` compares the
session with the database every time.

Each status maps to a required permission via `requiredPermission()`.

## Business rules

- Usernames (callsigns) must be unique. The forum decides whose name it is: when a player logs in
  with a name another account still has, that account gets its number added ("Name_12",
  `BzbbAuthenticator::freeName()`).
- A user can belong to at most ONE team at a time (`team` is nullable ManyToOne).
- Passwords are not used for authentication; the field exists only to satisfy the Symfony interface.
- The `adminComments` field is only visible to users holding the `USER_ADMIN_COMMENTS` permission.
- Status transitions (enable, disable, delete) each require a specific permission from `UserStatusEnum::requiredPermission()`.

### Deleting a player

"Delete player" never removes the row (the project owner, 2026-12-13): matches, ratings,
and messages of others point to it. The player gets the status `DELETED`, leaves their
team, and is gone from the player list and the pickers. Their page, matches, and messages
stay, and so does their callsign. The account comes back when the player logs in again, or
when an admin sets the status to `ACTIVE` on the edit page; the player is then without a
team. Deleting is therefore not a way to keep somebody out: that is `LOGIN_DISABLED` (the
project owner, 2026-12-26, replacing "only an admin restores" of 2026-12-13: every returning
player would have needed an admin).

The captain of an active team cannot be deleted (the project owner, 2026-12-13): an admin
or the captain makes another member captain first, or deactivates the team. The delete page
says so and links the team.

This page is the only way to delete a player. The profile form (`UserEditType`) offers
`ACTIVE` and `LOGIN_DISABLED` to whoever may set them, and the current status, so an admin
can edit or restore a deleted player. Players may delete their own account, but see no
status field.

### Bans

A ban keeps a player out of league matches, on the game servers (the project owner,
2026-12-15). It is apart from the status: a banned player can still log in, keeps their
team, and stays captain. `LOGIN_DISABLED` is for the website.

- **What it holds** (`UserBanEntity`, table `bzowl_user_ban`): the player, a public reason
  (up to 500 characters), who banned and when, the end (`endsAt`, empty for no end), and
  who lifted it early and when. Every ban stays as history.
- **Running**: not lifted, and no end or an end in the future (`isRunning()`). Nothing
  switches a ban off; it is worked out against the clock. `endsAt` is the first moment
  after the ban: "Until a date" ends when that day is over in UTC; 1 week, 2 weeks,
  1 month (a calendar month), and 3 months count from the moment of the ban.
  The ban page says the end before it is sent (`ban_end_controller.js`, which counts as
  `BanLengthEnum::endsAt()` does).
- **One at a time**: `UserBanService::ban()` locks the player's row while it checks, so two
  admins at once still make one ban. To change a ban, lift it and ban again. A second lift
  counts as done.
- **Who**: `USER_BAN`, given to admins only. The voter asks for it before the admin bypass,
  and nobody bans themself.
- **The line-up**: `MatchLineupService` refuses a line-up with a banned player, on any
  side and in every kind of match (`banned_player`, see
  [infrastructure/match-api.md](../infrastructure/match-api.md)). A match reported later is
  stored: its line-up was checked before the countdown. The exception is a fun match that started
  while the website did not answer: a banned player can be in it.
- **The player** gets a private message from the admin with the reason and the end, in UTC
  (`UserBanNotificationSubscriber`), if the account is active. Lifting and running out
  send none.
- **Public**: the player page shows the running ban to everyone, signed by the League
  Council, as on the old website; the admins' names are in the history, for admins only.
  `/bans` lists the bans like the news, 10 a page, until 12 months after they ended, then
  the announcements of the old website's page "Bans" (news entries with the page `Bans/`,
  no longer reachable as news). The list sends `X-Robots-Tag: noindex`; `/Bans/` leads
  there with a 301.
- **Taken over**: the old status `banned` becomes `ACTIVE` with a ban without an end, the
  reason "Banned on the old website.", and no date or admin. The old `login disabled`
  becomes `LOGIN_DISABLED`; any other status stops the migration.

## Service layer

### UserService (`src/Service/UserService.php`)

- `getListViewData()` -- returns active users for list display
- `getViewData(UserEntity, bool, ?float, ?int)` -- builds player view data; the boolean controls admin comments visibility, activity and matches played stay null unless a page shows them
- `getProfileViewData(UserEntity, bool, DateTimeImmutable)` -- the profile: adds the activity of the last 45 days and the number of matches the player was recorded in (`ActivityScore`, the rule team activity uses; see [seasons.md](seasons.md))
- `getListPage(int, PlayerSortEnum, PlayerSearch)` -- one page of the players a search finds (by default all active ones) in the given order, or null for a page that does not exist. PHP searches and sorts, because rating, activity, and last seen are worked out here
- `updateUser(UserEntity $editor, UserEntity $data)` -- persists profile changes
- `deleteUser(UserEntity $editor, UserEntity $target)` -- sets the status DELETED and takes the player off their team; throws `LogicException` for the captain of an active team

### AvatarManager (`src/Service/AvatarManager.php`)

- `uploadAvatar(UploadedFile, UserEntity|TeamEntity)` -- processes and stores avatar image
- `removeAvatar(UserEntity|TeamEntity)` -- deletes the avatar file and clears the filename

## Controller routes

### UserController (`src/Controller/UserController.php`)

| Route name          | Method   | Path                  | Permission            |
|---------------------|----------|-----------------------|-----------------------|
| app_user_list       | GET      | /users?q=…&show=…&sort=…&page=N | USER_VIEW   |
| app_user_show       | GET      | /users/{id}/show      | USER_VIEW (subject)   |
| app_user_edit       | GET/POST | /users/{id}/edit      | USER_EDIT (subject)   |
| app_user_delete     | GET/POST | /users/{id}/delete    | USER_DELETE (subject)  |
| app_user_invite     | POST     | /users/{id}/invite    | IS_AUTHENTICATED + TEAM_INVITE_CREATE |
| app_user_invitation_notice | GET | /users/{id}/invitation-notice | IS_AUTHENTICATED (signed hint) |

### UserBanController and BanController

| Route name          | Method   | Path                  | Permission            |
|---------------------|----------|-----------------------|-----------------------|
| app_user_ban        | GET/POST | /users/{id}/ban       | USER_BAN (subject)    |
| app_user_ban_lift   | GET/POST | /users/{id}/ban/lift  | USER_BAN (subject)    |
| app_ban_list        | GET      | /bans?page=N          | none                  |
| app_ban_list_old    | GET      | /Bans/ (301 to /bans) | none                  |

The player list is paginated (`UserService::LIST_PAGE_SIZE` = 50 per page, over
`UserRepository::findActiveWithTeam()`); pages outside the list answer 404. Every column
sorts the whole list (`App\Enum\PlayerSortEnum`, `?sort=rating-desc`): most recently seen
first by default, an unknown order shows that one. PHP sorts and cuts out the page, so the
list does not use the shared `ListPaginator`. The headings are those of the match lists,
see [infrastructure/frontend-stack.md](../infrastructure/frontend-stack.md).

The search above the list (`App\Dto\PlayerSearch`) is a plain GET form. `q` finds a part of
the callsign or of the team's name, without regard to case and accents, or a whole BZID;
`show` (`App\Enum\PlayerGroupEnum`: `all`, `with`, `without`) keeps the members of a team or
the players without one. An unknown `show` means all. Sorting and page links keep the
search. Only active players are found, by their callsign of today: former ones are not stored.

### Presence ("Online now")

Page 1 of the player list starts with "Online now": logged-in players whose browser
sent a presence heartbeat within `presence.online_window` (`config/services.yaml`,
default `PT3M`). The heartbeat is passive and independent of page caching:
`assets/controllers/presence_controller.js` (on `<body>` for logged-in users only)
sends a beacon to `POST /presence` (`src/Controller/PresenceController.php`) right away
and every 60 s while the tab is visible, and stops while it is hidden.

- Storage: `bzowl_user_presence` (`src/Entity/UserPresenceEntity.php`), one row per
  player, deliberately outside `bzowl_user` (heartbeats write every minute, the user
  row is read on every request). `UserPresenceRepository::touch()` writes at most every
  30 s per player; `findOnline()` / `countOnline()` filter active players.
- The endpoint accepts logged-in, same-origin requests only (`Sec-Fetch-Site`, else
  `Origin`), answers `204` with `Cache-Control: no-store`.
- A beacon can outlive its page and arrive after a login switch, still carrying the old,
  destroyed session cookie. So anonymous pings get a plain `401` (no `#[IsGranted]`, no
  redirect to the BZBB login), and `src/Subscriber/PresenceSessionCookieSubscriber.php`
  strips the session `Set-Cookie` from every `/presence` response. Without that, Symfony's
  SessionListener would delete the cookie for the empty session, which also wipes the
  browser's new session.
- Rendering: the player list carries the heading and the loading line; the list loads
  after the page from `/users/online` (`UserController::online()`,
  `templates/pages/user/_online.html.twig`; nothing in it names the viewer) with
  `assets/controllers/live_frame_controller.js`, which shows the failed line and, without
  a connection, its reason. It loads the list again
  every 5 minutes while the tab is visible, as often as the servers are asked. When the
  connection is lost or a refresh fails, the list stays, a line on top counts how old it is,
  and only "Try again" loads.
  The list itself is `templates/components/online_players.html.twig`.
  The legacy CMS add-on `onlineUserSystem` redirects to the player list.
- Players on game servers (`src/Service/OnlineNowService.php`): each player once, the
  tracked servers first with who plays there, then "Only on this website". A callsign is
  matched to the active account of that name, whatever its case ([servers.md](servers.md),
  "Business rules"); one without an account reads "no league account". Only viewers with
  `SERVER_VIEW` see the servers (the project owner, 2026-12-11), so the fragment differs
  by that permission; visitors see the players on this website only. The browser marks the
  viewer's card "You" and teammates' cards "Your team"
  (`assets/controllers/online_marks_controller.js`, from the account in the header).
  Above 12 people online (`OnlineNowService::OPEN_UP_TO`) every group is closed behind a
  button in its heading; the same controller opens it and says how many of the viewer's
  team are in it. The servers are
  asked again when their last answer is older than five minutes
  (`ServerListService::getServers()`); one that has not answered for ten minutes
  (`OnlineNowService::SILENT_AFTER_MINUTES`, the project owner, 2026-12-11) is one line,
  "no answer for 18 min", without its last players.
- Not yet: an "appear offline" setting.

The invite route dispatches an `InviteUserToTeamMessage` via Symfony Messenger for async processing,
and leads back to the player page with a signed hint `?_hash=…&at=…&by=…&invited=…` (team,
inviter, the server's time of the press; `UriSigner` signs the notice's address). Only then the
page has the frame `invitation-sending` (`role="status"`), which loads
`/users/{id}/invitation-notice` with the same hint. The page passes the hint on unchecked, so it
depends on its address only; the notice checks the signature, that the viewer is the inviter,
and that the press is less than 15 minutes ago, and otherwise answers with nothing to say
(200, `data-state="none"`, private and `no-store`). It works out the state from the database
on every check, in this order: the player is on the team now (nothing); an open invitation of
the team (sent; from a teammate it names them and links no message); an invitation answered or
withdrawn since the press (`respondedAt`; nothing); a refusal from `TeamInvitationGuard` (refused, with the reason, as
`role="alert"`); 2 minutes after the press (late, with "Check again"); otherwise on its way.
`assets/controllers/invitation_notice_controller.js` checks again after 3, 5, 10 and 15 seconds,
then every 30, only while the tab is visible, and stops at sent, refused or nothing, or after
15 minutes of failed checks; an answer in the same state is not drawn again, so only changes
are announced, and a refusal takes the frame's `role` away, as it is an alert of its own. Back
shows the cached notice and checks again at once. "Invite to Team" is
hidden while the notice says on its way or late (`_alerts.scss`). See design/daylight
"Invitations: while the invitation is on its way".

## Voter rules

### UserVoter (`src/Security/UserVoter.php`)

Uses `AnonVoterTrait` (anonymous viewing) and `AdminVoterTrait` (admin bypass).

- **USER_VIEW**: granted if the user (or anon) holds the permission.
- **USER_EDIT / USER_DELETE**: owner can edit/delete their own profile; admins can edit/delete any user; otherwise denied.
- **USER_RENAME**: no group in `$groupConfiguration` holds it, so only admins get it, through the admin bypass. `UserEditType` adds the username field only with it: players and referees edit the rest of their profile, and admins can change an inappropriate name. Every forum login sets the name back to the forum's (`BzbbAuthenticator`), unless an admin disables the login.
- **Admins**: full bypass for all user operations via `AdminVoterTrait`.
- **USER_ADMIN_COMMENTS**: checked separately in the controller, not in the voter.
- **USER_BAN**: checked before the admin bypass, so admins need the permission itself; nobody bans themself.

## Related files

- `src/Entity/UserEntity.php`
- `src/Enum/UserStatusEnum.php`
- `src/Enum/PermissionEnum.php` (USER_VIEW, USER_EDIT, USER_RENAME, USER_DELETE, USER_DISABLE, USER_ENABLE, USER_ADMIN_COMMENTS, USER_BAN)
- `src/Service/UserService.php`
- `src/Service/AvatarManager.php`
- `src/Controller/UserController.php`
- `src/Security/UserVoter.php`
- `src/Repository/UserRepository.php`
- `src/Form/Type/UserEditType.php`
- `src/Form/Type/UserDeleteType.php`
- `src/Message/InviteUserToTeamMessage.php`
- `src/Entity/UserBanEntity.php`, `src/Repository/UserBanRepository.php`, `src/Enum/BanLengthEnum.php`
- `src/Service/UserBanService.php`, `src/Controller/UserBanController.php`, `src/Controller/BanController.php`
- `src/Form/Type/UserBanType.php`, `src/Subscriber/UserBanNotificationSubscriber.php`

## See also

- [docs/domain/teams.md](teams.md) -- team membership and invitations
- [docs/domain/messaging.md](messaging.md) -- private messaging between users
- [docs/infrastructure/](../infrastructure/) -- authentication and security configuration
