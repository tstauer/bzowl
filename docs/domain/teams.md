# Teams Domain

## Overview

Teams are the core competitive unit in BZOWL. Players form teams, compete in matches that
affect ELO ratings, and manage membership through invitations. This is the richest domain
context, spanning team lifecycle, invitation workflow, and async message processing.

## Key entities

### TeamEntity (`src/Entity/TeamEntity.php`, table: `bzowl_team`)

| Field              | Type / Mapping                           | Notes                                    |
|--------------------|------------------------------------------|------------------------------------------|
| id                 | int, auto-generated                      | Primary key                              |
| name               | string(50), unique (`NAME_MAX_LENGTH`)   | Default: 'think of a good name'         |
| owner              | OneToOne -> UserEntity                   | Team captain, nullable                   |
| members            | OneToMany -> UserEntity (mappedBy: team) | All current members                      |
| matchHistory       | OneToMany -> MatchResultEntity           | Past match results; the displayed rating is derived from these (see matches.md) — there is no score column |
| logoUrl            | string(255), nullable                    | External logo URL                        |
| avatarFilename     | string(255), nullable                    | Uploaded team avatar                     |
| description        | string, default ''                       | Rendered HTML                            |
| rawDescription     | string(5000), default ''                 | Source markup                            |
| isPubliclyJoinable | bool, default true                       | Whether anyone can join without invite   |
| created            | DateTimeImmutable                        | Set in constructor                       |
| isDeactivated      | bool, default false                      | Soft-delete flag for teams with matches  |

### TeamInvitationEntity (`src/Entity/TeamInvitationEntity.php`, table: `bzowl_team_invitation`)

| Field        | Type / Mapping                    | Notes                                         |
|--------------|-----------------------------------|-----------------------------------------------|
| id           | int, auto-generated               | Primary key                                   |
| team         | ManyToOne -> TeamEntity           | CASCADE delete                                |
| invitedUser  | ManyToOne -> UserEntity           | CASCADE delete                                |
| inviter      | ManyToOne -> UserEntity           | CASCADE delete                                |
| token        | string(64), unique                | Generated via `bin2hex(random_bytes(32))`     |
| status       | InvitationStatusEnum              | PENDING, ACCEPTED, DECLINED, REVOKED          |
| createdAt    | DateTimeImmutable                 | Set in constructor                            |
| expiresAt    | DateTimeImmutable                 | +14 days from creation                        |
| respondedAt  | DateTimeImmutable, nullable       |                                               |

The only unique key is `token`. A team can invite the same player many times, and the player
can give the same answer more than once (decline twice, or join, leave, and join again).
`InviteUserToTeamMessageHandler` keeps it to one open invitation per team and player (see
Async Messenger messages). An open invitation the app takes back (deactivation, an accept
that comes too late) is deleted rather than marked REVOKED: nothing shows an invitation once
it is no longer open.

Key methods: `isExpired()`, `isPending()` (pending AND not expired).

### InvitationStatusEnum (`src/Enum/InvitationStatusEnum.php`)

PENDING, ACCEPTED, DECLINED, REVOKED.

## Business rules

- A user can only belong to ONE active team at a time.
- A user cannot create a new team while already on a team.
- Team owners (captains) cannot leave their own team. A team always has a captain from its
  own roster: the captain hands the captaincy to another member with the "Captain" field
  on the team edit page (`TeamEditType`, `NotNull` and limited to members), then leaves
  as a plain member. Everyone involved except whoever made the change gets a private message.
- Only the captain (or an admin) can remove ("Remove from team") another member. The
  captain can never be removed, and the removed member gets a private message from the
  remover. Legacy bz-owl called this "kick"; the UI avoids that word because `/kick` in
  BZFlag disconnects a player from a game server.
- Only the captain can edit, deactivate, or delete their team (`TEAM_CAPTAIN_*`,
  which every verified player holds). Admins hold `TEAM_ANY_*` and can do this to every
  team. A captain without `TEAM_CAPTAIN_*` (for example an unverified member made
  captain) cannot manage the team.
- The team description is optional on create and edit, as in legacy bz-owl (stored as `''`).
- Team names follow the rules in `TeamNameType`, shared by creating and renaming:
  - Several spaces in a row count as one ("Night  Shift" is stored as "Night Shift");
    spaces at the ends are removed, and accents are stored joined to their letter.
  - A name is required and has at most 50 characters, as many as the column holds.
  - Only letters of any language (with their vowel signs and accents), digits, spaces,
    punctuation, and maths and currency symbols such as `+ < = > | ~ $ €`, plus `^` and
    the backtick. Emoji, pictures such as ★, control characters, and invisible characters
    (Unicode's Default_Ignorable_Code_Point) are refused: they look different on every
    phone, are read out as words, do not show in the game, or make two names look the
    same. So are characters above U+FFFF (bold maths letters such as "𝐍", rare Chinese
    characters), which not every device shows. Look-alike letters from other
    alphabets (a Cyrillic "і" in "Nіght") are still accepted.
  - Another team's name is taken, a deactivated team's too (the column is unique). On
    MySQL names are compared without case or accents; the tests run on SQLite, which
    compares exactly.
- A team cannot be named "no team", "none", or "teamless", because the player list shows
  "no team" for players without a team. "No league team", "red", "green", "blue", "purple",
  and "rogue" are refused too: a match names a side without a league team after its color
  ([matches.md](matches.md#business-rules), "Sides without a team"). Only letters and digits are compared, ignoring
  case, so "No Team", "noteam", and "(no-team)" are refused too; "No Team Spirit" is not.
  Creating and renaming share the check in `TeamNameType`. The list is the
  `team.reserved_names` parameter in `config/services.yaml`; an empty list allows every
  name. A team that already has such a name keeps it until someone saves its edit form,
  which then asks for another name.
- Teams WITH match history are deactivated (soft delete via `isDeactivated`), not hard-deleted.
- Teams WITHOUT match history are permanently hard-deleted, and their uploaded picture with
  them. A deactivated team keeps its picture.
- A team is in exactly one of three states: active, inactive, or deactivated.
  `TeamStatusEnum` names them. It does not work them out: deactivated is the stored
  `isDeactivated`, and active or inactive follows from the team's last match.
- Active and inactive: a team that played a match (any type) or was founded in the last 45
  days is active and ranked (`ActivityScore::isCurrent`); the others are listed on the team
  list's Inactive tab, not ranked, and their page says "not ranked". A match makes a team
  active again. So a new team is ranked from its founding, at the start rating, before its
  first match.
- Deactivated teams have a list of their own (`/teams/deactivated`), the same for every
  viewer, linked as "Deactivated teams (n)" under the Inactive tab when there are any.
- Only admins can reactivate deactivated teams, one team at a time from its page
  (`/teams/{id}/reactivate`): the new captain is chosen in a single-choice player picker
  that finds only active players without a team (`TeamlessPlayerAutocompleteType`).
- A deactivated team's page stays readable for everyone (match lists and tables link to it):
  "Deactivated", not ranked, its members (normally none), its matches and record. Only an
  admin's actions frame offers anything: "Reactivate" (`_actions_deactivated.html.twig`).
- Deactivating records when, by whom, whether that was the captain then, and how many
  members it removed (`deactivatedAt`, `deactivatedBy`, `deactivatedByCaptain`,
  `deactivatedMemberCount`); reactivating clears them. Teams deactivated before 2026-12-10
  have no record.
- Invitations expire after 14 days. When nobody answered by then, the league tells the inviter,
  and the captain too when someone else invited ([messaging.md](messaging.md)); who is still on
  the team also reads how to invite the player again, if the player's account is active.
- A team has at most one open invitation per player. Once it expired, was declined, was
  revoked, or was accepted and the player left again, the team can invite the player again.
- Any player may be invited, also one on another team. Accepting needs the player to be on
  no team (a captain hands over the captaincy and leaves first); declining is always
  possible. The player page offers "Invite to Team" for any active player who is not on the
  captain's own team.
- The invited player answers on the inviting team's page: a notice under its head, loaded
  into the frame `invitation` from `/teams/{id}/invitation-notice`, since it differs per
  viewer. It shows Accept (only to a player on no team), Decline, and for a player on a team
  the way off it (`TeamService::getInvitationAcceptHint()`: leave, hand over the captaincy,
  delete, or deactivate the own team). An invitation that ended says why there instead
  (expired, withdrawn, declined), and an accepted one says so in green, each for 30 days
  after it ended (`respondedAt`, or `expiresAt` for an expired one). Neither names the
  team, and a deleted team's invitations go with it (`onDelete: CASCADE`). Accept and Decline ask first, on their own page, as
  deactivating a team does; a link to an ended invitation leads back to that notice.
- After removing a member, the team page says so under its head: who was removed, that the
  website sent them a private message in the remover's name (linked while the remover keeps
  their copy), and "Removed by mistake? Invite them again." The redirect carries the hint
  `?removed=<id>`; only then the page has the frame `member-removed` (`role="status"`), which
  loads `/teams/{id}/member-removed-notice?removed=<id>` (private). The frame checks the hint:
  the viewer may remove this team's members, the player is not on the team, and the viewer's
  newest website notice to them (`MessageRepository::findLatestNoticeTo()`, no one-time key)
  is at most 15 minutes old. Otherwise it stays empty. A reload repeats the notice until then;
  the team page without the hint, or another device, never shows it. Back shows it again
  from Turbo's cache, without asking the server (the user, 2026-11-14).
- After "Invite to Team", the player page follows the invitation, which the worker makes in
  the background: on its way, late after 2 minutes, invited, or refused with the reason.
  How it works is in [users.md](users.md) (`app_user_invitation_notice`).
- The list `/teams/invitations` shows the player's open invitations without buttons; each
  team links to its notice. The private message of a new invitation links
  there too. A decline sends the inviter a private message from the player, and the
  captain one when someone else invited (`TeamInvitationNotificationSubscriber`). What a team sent shows on the team page only.
- Non-public teams (`isPubliclyJoinable = false`) require a pending invitation to join.
  Joining that way marks the invitation accepted.
- Public teams can be joined freely by any teamless user.
- Deactivated teams cannot be joined, edited, or have members removed, and nobody can invite
  to them.
- Deactivating a team deletes its open invitations (expired ones too), so nobody can join it
  through one. An accept that arrives afterwards finds nothing and ends quietly; the player
  is not told. Only an accept that gets through between the deactivation and the cleanup's
  delete (or when the cleanup failed) still finds the open invitation: it deletes it, and
  the player gets a private message from the inviter. Both sides lock the team row, so
  whoever comes second sees the other's change.
- Whoever is still on a deactivated team (a join in the very moment of deactivating, older
  data) can leave it, the captain too. "Your team" on the home page says what happened and
  links to the team's page and to the leave page, whose Cancel leads home.

## Service layer

### TeamService (`src/Service/TeamService.php`)

- `getListViewData()` -- `TeamListViewData`: teams that are not deactivated, split into the active tab (sorted by current rating, derived from match history; equal ratings fall back to alphabetical) and the inactive tab (latest match first, never played last)
  - Everything per team (rating, latest match, activity, and member count) comes from one query for all teams, so the number of queries does not grow with the league; `tests/Application/TeamPagesQueryCountTest.php` checks it for the three team lists and the team page's members. An entry carries only what the tables show (`TeamListTeamViewData`), nothing that depends on the viewer
- `getViewData(TeamEntity, bool)` -- team detail view data; `score` is the team's latest match rating (default 1200 without matches), not the `bzowl_team.score` column
- `activity` (list and detail) -- activity score of the last 45 days, computed by `src/Service/ActivityScore.php`, the rule the season's most active players share (see [seasons.md](seasons.md))
- `createTeam(UserEntity $owner, TeamEntity)` -- creates team, assigns owner and membership
- `updateTeam(UserEntity $editor, TeamEntity, ?UserEntity $previousCaptain)` -- persists team
  edits; when the edit form changed the captain, dispatches `TeamCaptainChangedEvent`
- `deactivateTeam(UserEntity $editor, TeamEntity)` -- soft-deletes team (has match history): locks
  and reloads the team row, removes every member and the captain, saves, then dispatches
  `TeamDeactivatedEvent`
- `deleteTeam(UserEntity $editor, TeamEntity)` -- hard-deletes team (no match history)
- `joinTeam(UserEntity, TeamEntity)` -- adds user to team: locks the team row and then the
  player's (the order accepting uses), asks `TeamVoter` for TEAM_JOIN again under the locks
  and throws `AccessDeniedException` when the answer changed (for example, the player joined
  another team meanwhile), and marks the team's open invitation to the player accepted
- `leaveTeam(UserEntity, TeamEntity)` -- removes user from team
- `removeMember(UserEntity $actor, TeamEntity, UserEntity $member)` -- captain removes a
  member; throws `LogicException` for the captain or a non-member, then dispatches
  `TeamMemberRemovedEvent`
- `reactivateTeam(UserEntity $admin, TeamEntity, UserEntity $newOwner)` -- admin-only reactivation
- `getDeactivatedListViewData()` -- the deactivated teams for their own list, latest match first, never played last
- `countDeactivatedTeams()` -- how many teams are deactivated, for the link under the Inactive tab

### Async Messenger messages

All invitation actions are dispatched to Symfony Messenger. Invite and Revoke go to the
worker (`async`). Accept and Decline run at once (`sync` in `config/packages/messenger.yaml`),
so the team page the player lands on already shows the result; a refusal there leaves the
page as it is, and the notice then shows what is true now.

- `InviteUserToTeamMessage` (`src/Message/InviteUserToTeamMessage.php`)
- `AcceptTeamInvitationMessage` (`src/Message/AcceptTeamInvitationMessage.php`)
- `DeclineTeamInvitationMessage` (`src/Message/DeclineTeamInvitationMessage.php`)
- `RevokeTeamInvitationMessage` (`src/Message/RevokeTeamInvitationMessage.php`)
- `ExpireTeamInvitationMessage` (`src/Message/ExpireTeamInvitationMessage.php`): made with the
  invitation by `TeamInvitationExpirySubscriber` and held back by the transport until a minute
  after it expired. It changes no row, since the date alone says that an invitation expired; its
  handler sends `TeamInvitationExpiredEvent` when the invitation is still unanswered.

Several workers may handle the first four at the same time, and the website changes the same rows.
So each handler decides under the team row lock, on what it reads again there; whoever
comes second waits for the lock and sees the first one's change:

- `InviteUserToTeamMessageHandler` locks the team row and reads the player again. It refuses
  with `TeamInvitationGuard::refusal()` (team deactivated, player not active, inviter not on
  the team, inviter may not invite; in that order), the reasons the inviter's player page
  names too (see [users.md](users.md)), and checks `hasPendingInvitation()` (expired invitations do not count)
  and saves the new invitation before the lock is released. Two invitations for the same
  player at the same moment therefore give one, not two.
- `AcceptTeamInvitationMessageHandler` locks the team row like `deactivateTeam`, then the
  player's row (joining another team on the website changes only that one), and reads the
  invitation again. An open invitation of a deactivated team is withdrawn (see Business
  rules); otherwise it asks `TeamInvitationVoter` with `isGrantedForUser()`, the same rule
  as the Accept button.
- `DeclineTeamInvitationMessageHandler` and `RevokeTeamInvitationMessageHandler` lock the
  team row and read the invitation again too, so neither overwrites an answer another one
  saved meanwhile (a decline after an accept is refused, not marked declined).

The invitation is read again with `TeamInvitationRepository::findFresh()`: `find()` returns
the copy already loaded, and `refresh()` keeps that copy when the row is gone. A refusal
decided under the lock is returned from `wrapInTransaction()` and thrown after it, because
Doctrine closes the entity manager when the transaction throws.

`RevokeTeamInvitationMessageHandler` asks `TeamInvitationVoter` with
`isGrantedForUser()` (see Voter rules), so the worker lets through exactly the people who
see the Revoke button: the captain, members with the revoke permission, and admins.

Every refusal of these four handlers (for example a missing player or revoker,
not for this player, no longer pending, or not allowed) throws
`UnrecoverableMessageHandlingException`, so Messenger does not retry it.

The same action twice (a double click, or a message handled again), or an invitation that
ended some other way meanwhile, is not a refusal. When there is nothing left to do, the
handler logs it at info level and returns, with no event, so nobody is told twice and the
failed queue holds only real refusals. An accept or decline of an invitation that is gone
logs a notice instead, because the same line would show an id that never existed. Nothing
left to do means exactly:

| Handler | Nothing left to do when |
|---------|-------------------------|
| Invite  | the team has an open invitation for the player, or the player is on the team |
| Accept  | the invitation is accepted and the player is on that team (a player who has left since is refused), or the invitation is gone |
| Decline | the invitation is declined, revoked, expired, or gone |
| Revoke  | the invitation is revoked, declined, or gone (deactivating the team deletes it) |

Known gaps:

- `TeamService::createTeam()` and `reactivateTeam()` set the player's team without the
  team-then-player locks, so one of them at the same moment as an accept can overwrite it.
- Joining through an open invitation marks it accepted but sends no
  `TeamInvitationAcceptedEvent`, so a notice to the captain built on that event would miss
  these joins.
- An invite for a player deleted at the same moment, and a join of a team deleted at the
  same moment, fail on the foreign key: the invite is retried and then lands in the failed
  queue, the join shows an error page. Both are very rare.

### Domain events

- `TeamDeactivatedEvent` (`src/Event/TeamDeactivatedEvent.php`) is dispatched synchronously
  by `TeamService::deactivateTeam()` after the save. `TeamInvitationCleanupSubscriber`
  (`src/Subscriber/TeamInvitationCleanupSubscriber.php`) deletes the team's open invitations
  with `TeamInvitationRepository::deletePendingInvitationsForTeam()`. It runs after the save,
  not in the same transaction: if it fails, accepting is still refused and the invitations
  expire.
- `TeamInvitationWithdrawnEvent` (`src/Event/TeamInvitationWithdrawnEvent.php`) is dispatched
  by `AcceptTeamInvitationMessageHandler` when the team was deactivated before the accept got
  through and the invitation was still open. `TeamInvitationNotificationSubscriber` sends
  the player a private message from the inviter.

- `TeamMemberRemovedEvent` (`src/Event/TeamMemberRemovedEvent.php`) is dispatched
  synchronously by `TeamService::removeMember()` (not from a Messenger handler, so the
  roster is up to date on the redirect). `TeamMemberNotificationSubscriber`
  (`src/Subscriber/TeamMemberNotificationSubscriber.php`) sends the removed member a
  private message via `MessageService::createMessage()`, with the remover as sender.
- `TeamCaptainChangedEvent` (`src/Event/TeamCaptainChangedEvent.php`) is dispatched
  synchronously by `TeamService::updateTeam()` when the captain changed. The same
  subscriber sends one private message from whoever made the change to the new and the
  previous captain, leaving out the sender (a captain handing over only messages the new
  captain; an admin messages both).

## Controller routes

### TeamController (`src/Controller/TeamController.php`)

| Route name                      | Method   | Path                               | Permission                     |
|---------------------------------|----------|------------------------------------|---------------------------------|
| app_team_list                   | GET      | /teams                             | TEAM_VIEW                      |
| app_team_list_inactive          | GET      | /teams/inactive                    | TEAM_VIEW                      |
| app_team_list_deactivated       | GET      | /teams/deactivated                 | TEAM_VIEW                      |
| app_team_show                   | GET      | /teams/{id}/show                   | TEAM_VIEW (subject)            |
| app_team_create                 | GET/POST | /teams/create                      | TEAM_CREATE (subject)          |
| app_team_edit                   | GET/POST | /teams/{id}/edit                   | TEAM_CAPTAIN_EDIT (subject)    |
| app_team_description_preview   | POST     | /teams/{id}/description-preview    | TEAM_CAPTAIN_EDIT (subject)    |
| app_team_deactivate             | GET/POST | /teams/{id}/deactivate             | TEAM_CAPTAIN_DEACTIVATE (subject) |
| app_team_delete                 | GET/POST | /teams/{id}/delete                 | TEAM_CAPTAIN_DELETE (subject)  |
| app_team_join                   | GET/POST | /teams/{id}/join                   | TEAM_JOIN (subject)            |
| app_team_leave                  | GET/POST | /teams/{id}/leave                  | TEAM_LEAVE (subject)           |
| app_team_member_remove          | GET/POST | /teams/{id}/members/{memberId}/remove | TEAM_CAPTAIN_REMOVE_MEMBER (subject) |
| app_team_member_removed_notice  | GET      | /teams/{id}/member-removed-notice  | IS_AUTHENTICATED, TEAM_VIEW (subject) |
| app_team_reactivate_team        | GET/POST | /teams/{id}/reactivate             | TEAM_REACTIVATE                |
| app_team_invitation_list        | GET      | /teams/invitations                 | IS_AUTHENTICATED               |
| app_team_invitation_accept      | POST     | /teams/invitations/{id}/accept     | TEAM_INVITATION_ACCEPT (subject)|
| app_team_invitation_decline     | POST     | /teams/invitations/{id}/decline    | TEAM_INVITATION_DECLINE (subject)|
| app_team_invitation_revoke      | POST     | /teams/invitations/{id}/revoke     | TEAM_INVITATION_REVOKE (subject)|

The deactivate route redirects to delete when the team has no matches, and vice versa.
Join, leave, and delete say "What happens" first, only what is true for this team.
The member remove route answers 404 when the member is the captain, not on this team, or
the team is deactivated; after removing, it redirects to the team page with `?removed=<id>`.

## Voter rules

### TeamVoter (`src/Security/TeamVoter.php`)

Uses `AnonVoterTrait` and `AdminVoterTrait`.

- **TEAM_VIEW**: granted via permission check (supports anonymous).
- **TEAM_CREATE**: denied if user is already on a team; otherwise checks permission.
- **TEAM_JOIN**: denied if already a member, team is deactivated, or user is on another team. Public teams check permission; non-public teams require a pending invitation.
- **TEAM_LEAVE**: denied if the user is not a member, or is the captain of an active team. On a
  deactivated team every member may leave, its captain too.
- **TEAM_CAPTAIN_EDIT / TEAM_CAPTAIN_DEACTIVATE / TEAM_CAPTAIN_DELETE**: granted to the
  captain holding that permission, or to anyone holding the matching `TEAM_ANY_*`
  permission (`GU-LEAGUE.ADMINS`).
- **TEAM_INVITE_CREATE / TEAM_INVITATION_VIEW / TEAM_INVITATION_REVOKE**: denied for a deactivated
  team; otherwise owner always granted; team members can view invitations; other actions check permission.
- **TEAM_CAPTAIN_REMOVE_MEMBER**: only the team's captain; the permission string alone
  grants nothing, and it is not assigned to BZBB groups. Denied on deactivated teams.
- **TEAM_REACTIVATE**: admin-only (always denied for non-admins).
- **Admins**: full bypass for all operations except join/leave (which have their own logic).

### TeamInvitationVoter (`src/Security/TeamInvitationVoter.php`)

- **TEAM_INVITATION_ACCEPT / DECLINE**: only the invited user can respond, admins included
  (answering is the player's own choice), the invitation must be pending, and its team must
  not be deactivated. ACCEPT also needs the player to be on no team.
  `AcceptTeamInvitationMessageHandler` asks this voter too, so the worker follows the same rule.
- **TEAM_INVITATION_REVOKE**: team owner can always revoke; team members need TEAM_INVITATION_REVOKE permission. Invitation must be pending.
  `RevokeTeamInvitationMessageHandler` asks this voter too, so the worker follows the same rule.
- **Admins**: full bypass for REVOKE only.

## Related files

- `src/Entity/TeamEntity.php`
- `src/Entity/TeamInvitationEntity.php`
- `src/Enum/InvitationStatusEnum.php`
- `src/Enum/PermissionEnum.php` (TEAM_* permissions)
- `src/Enum/TeamStatusEnum.php` (the three team states)
- `src/Service/TeamService.php`
- `src/Service/AvatarManager.php`
- `src/Controller/TeamController.php`
- `src/Security/TeamVoter.php`
- `src/Security/TeamInvitationVoter.php`
- `src/Repository/TeamRepository.php`
- `src/Repository/TeamInvitationRepository.php`
- `src/Form/Type/TeamCreateType.php`
- `src/Form/Type/TeamEditType.php`
- `src/Form/Type/TeamNameType.php`
- `src/Form/Type/TeamDeleteType.php`
- `src/Form/Type/TeamJoinType.php`
- `src/Form/Type/TeamLeaveType.php`
- `src/Form/Type/TeamMemberRemoveType.php`
- `src/Form/Type/TeamReactivateCaptainType.php`
- `src/Form/Type/TeamlessPlayerAutocompleteType.php`
- `src/Message/InviteUserToTeamMessage.php`
- `src/Message/AcceptTeamInvitationMessage.php`
- `src/Message/DeclineTeamInvitationMessage.php`
- `src/Message/RevokeTeamInvitationMessage.php`
- `src/Event/TeamMemberRemovedEvent.php`
- `src/Event/TeamCaptainChangedEvent.php`
- `src/Event/TeamDeactivatedEvent.php`
- `src/Event/TeamInvitationWithdrawnEvent.php`
- `src/Subscriber/TeamMemberNotificationSubscriber.php`
- `src/Subscriber/TeamInvitationCleanupSubscriber.php`
- `src/Subscriber/TeamInvitationNotificationSubscriber.php`
- `src/Dto/DeactivatedTeamViewData.php` (the home page's "Your team" on a deactivated team)

## See also

- [docs/domain/users.md](users.md) -- user accounts and team membership field
- [docs/domain/matches.md](matches.md) -- match results that determine team ELO and deletion behavior
- [docs/patterns/](../patterns/) -- async Messenger patterns used by invitations
