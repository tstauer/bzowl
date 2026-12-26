# Messaging Domain

## Overview

The messaging system provides private communication between users and teams. Messages support
threading via self-referencing parents, can be addressed to both individual users and entire
teams, and use per-recipient read/delete tracking. Privacy is strictly enforced -- admins
cannot read other users' messages.

## Key entities

### MessageEntity (`src/Entity/MessageEntity.php`, table: `bzowl_message`)

| Field          | Type / Mapping                                | Notes                                       |
|----------------|-----------------------------------------------|---------------------------------------------|
| id             | int, auto-generated                           | Primary key                                 |
| sender         | ManyToOne -> UserEntity, nullable             | Message author; null: the league wrote it   |
| subject        | string(255)                                   | Message subject line                        |
| content        | text(65535)                                   | Message body                                |
| sentAt         | DateTimeImmutable                             | Set in constructor                          |
| recipients     | OneToMany -> MessageRecipientEntity           | Cascade persist + remove                    |
| addressedTeams | ManyToMany -> TeamEntity                      | Join table: `bzowl_message_addressed_teams` |
| addressedUsers | ManyToMany -> UserEntity                      | Join table: `bzowl_message_addressed_users` |
| parent         | ManyToOne -> self, nullable                   | Thread parent for replies                   |
| submissionKey  | string(32), nullable                          | Hash of the sending form's one-time key and what was sent; unique with `sender_id` (`uniq_message_submission`, migration `Version20261031081529`); null for notices the website sends |

Method: `addRecipient(MessageRecipientEntity)`.

### MessageRecipientEntity (`src/Entity/MessageRecipientEntity.php`, table: `bzowl_message_recipient`)

| Field     | Type / Mapping                 | Notes                                 |
|-----------|--------------------------------|---------------------------------------|
| id        | int, auto-generated            | Primary key                           |
| message   | ManyToOne -> MessageEntity     | Not nullable                          |
| user      | ManyToOne -> UserEntity        | Not nullable                          |
| folder    | MessageFolderEnum              | INBOX or OUTBOX                       |
| status    | MessageStatusEnum              | READ or UNREAD                        |
| isDeleted | bool, default false            | Soft-delete per recipient             |

### MessageFolderEnum (`src/Enum/MessageFolderEnum.php`)

INBOX, OUTBOX.

### MessageStatusEnum (`src/Enum/MessageStatusEnum.php`)

READ, UNREAD.

## Business rules

- Recipients can be individual users AND/OR teams.
- When a team is addressed, each team member gets an individual `MessageRecipientEntity` record.
- De-duplication is required when a user is both a direct recipient and a member of an addressed team
  (covered by `MessageServiceTest::testCreateMessageGivesEveryRecipientExactlyOneCopy`).
- Only who can receive a message can be a recipient: active players other than the sender, and teams
  that are not deactivated and have members (`UserRepository::createRecipientQueryBuilder()`,
  `TeamRepository::createRecipientQueryBuilder()`). The same rule drives the suggestions, the accepted
  form values, the `?user=` / `?team=` links, and the reply.
- A person cannot write to a player who is not active (login disabled, or deleted): the form refuses the
  value when the message is sent. Accepting it would leave the sender waiting for an answer nobody can
  give (`MessageCreatePageTest::testPlayerWhoIsNotActiveIsRejectedAsARecipient`).
- A team message goes to every member, whatever the status of their account. The copy waits in the
  inbox: a player whose login is switched on again finds what arrived meanwhile. Leaving such members
  out was considered and dropped, because it would lose exactly the messages a returning player needs
  (for one: "you were removed from the team").
- **Admins CANNOT read other users' private messages.** Privacy is enforced in the voter -- there is no admin bypass.
- A message without a sender comes from the league, for what no person caused (an expired team
  invitation, see [teams.md](teams.md)). It shows the owl and the site's name, says that it is
  automatic, and cannot be answered (`app_message_reply` and `app_message_reply_all` give 404). Nobody has a Sent copy of it.
  A notice about what a person did comes from that person, so it can be answered.
  For one: a player banned from league matches gets the reason and the end from the admin who
  banned them (`UserBanNotificationSubscriber`, see [users.md](users.md#bans)), if the account is active.
- Deleting a message is a per-recipient soft delete (`isDeleted` flag). Nothing a player does deletes the message itself.
  A soft-deleted copy disappears from the user's folder list and can no longer be viewed, replied to or
  deleted again by that user; every other participant keeps their copy. There is no trash folder.
- The upkeep run (`bin/console app:maintenance`, `MaintenanceCommand`) deletes for good what nobody can
  reach any more: a message whose every copy is soft-deleted, or that has no copy, together with its copies
  (`MessageRepository::deleteOrphanedMessages()`, `MessageRepositoryTest`). A message that a remaining one
  answers stays, because the chain of answers tells which conversation a message belongs to; a conversation
  nobody holds goes completely. Nothing runs it on a schedule; an operator does. Accepted: once a message is
  gone, the same form sent again delivers it again, and a copy the player deleted no longer counts as
  "opened" for the e-mails below.
- The same form sent twice (a double click, a retry after a lost answer) delivers the message once,
  for a new message and a reply alike: both forms carry a one-time key (`SubmissionKeyType`), stored
  together with what was sent, and a repeat by the same sender leads to the message sent first
  (`MessageService::createMessage()`). The same form with a changed text is a new message.
  Notices the website sends itself have no key and are never taken for a repeat. A repeat after the
  sender deleted their own copy leads to "Message not found." (the message is not sent again).
- Threading is achieved via the `parent` self-reference. Replies auto-prepend "Re: " to the subject (avoiding duplication).
  A message lists the ones it answers under "Earlier in this conversation", only those the viewer
  holds a copy of (`MessageService::earlierMessages()`).
- "Reply" goes to the original sender only, "Reply to all" to everyone in the conversation (the sender, the
  players, and the teams), never to the person replying or anyone who can no longer receive it
  (`MessageService::addressReply()`; the user, 2026-12-12). "Reply to all" shows only when it reaches more
  people (`canReplyToAll()`). A reply to one's own message goes to everyone it was sent to.
- A sender without any copy of the message gets no reply: they left the conversation on the old
  website, and only its members of today have copies here. Everyone who sends a message here has a
  copy; deleting it only marks it, so replies still arrive.
- Messages are organized into folders (INBOX, OUTBOX) per recipient.
- Folder-based browsing is supported via `/messages/folder/{folder}`.

## Service layer

### MessageService (`src/Service/MessageService.php`)

- `getListViewData(UserEntity, MessageFolderEnum)` -- messages for a user in a given folder
- `getViewDataByUser(UserEntity, MessageEntity)` -- single message detail, scoped to user; returns null if user is not a recipient
- `markAsRead(UserEntity, MessageEntity)` -- flips the viewing user's own recipient copy from UNREAD to READ (no write if already read); `app_message_show` calls it, which clears the "New" badge in the inbox list
- `unreadInbox(UserEntity)` -- how many INBOX copies of the user are unread and not deleted (via `MessageRecipientRepository::countUnreadInbox()`), with the player and the time (`UnreadInboxViewData`); feeds the badge on the Inbox folder tab and the envelope in the header
- `createMessage(?UserEntity $sender, MessageEntity)` -- creates (null: from the league) the message, expands team recipients into individual `MessageRecipientEntity` records, handles de-duplication; returns the stored message, which for a repeat of the same form is the one sent first
- `deleteForUser(UserEntity, MessageEntity)` -- soft-deletes the user's own copy (sets `isDeleted`); throws `LogicException` if the user holds no active copy

List and detail lookups only consider copies with `isDeleted = false`.

## Controller routes

### MessageController (`src/Controller/MessageController.php`)

Entire controller requires `IS_AUTHENTICATED`.

| Route name           | Method   | Path                        | Permission                  |
|----------------------|----------|-----------------------------|-----------------------------|
| app_message_list     | GET      | /messages                   | MESSAGE_VIEW                |
| app_message_show     | GET      | /messages/{id}/show         | MESSAGE_VIEW (subject)      |
| app_message_create   | GET/POST | /messages/create            | MESSAGE_CREATE              |
| app_message_folder   | GET      | /messages/folder/{folder}   | MESSAGE_VIEW                |
| app_message_reply    | GET/POST | /messages/{id}/reply        | MESSAGE_VIEW + MESSAGE_CREATE|
| app_message_reply_all | GET/POST | /messages/{id}/reply-all   | MESSAGE_VIEW + MESSAGE_CREATE|
| app_message_delete   | GET/POST | /messages/{id}/delete       | MESSAGE_DELETE (subject)    |

`app_message_create` and the two replies share `MessageEditType` and
`templates/pages/message/create.html.twig`. Recipients are one picker, "To", for
players and teams (`RecipientAutocompleteType`; see
[design/daylight.md](../design/daylight.md#pickers)). The page only carries the chosen
entries (values `player:12`, `team:3`); suggestions come from the ux-autocomplete
endpoint `/autocomplete/recipient` (`src/Form/Autocomplete/RecipientAutocompleter.php`)
while the user types, grouped into players and teams. `MessageEditType` copies the
field into `addressedUsers` and `addressedTeams`; at least one recipient is required. `?user=ID` and `?team=ID`
start the form with that player or team chosen (`MessageService::prefillRecipients()`;
anyone who cannot be a recipient, and unknown ids, are ignored). The player page
links there as "Send message", the team page as "Message the team" (only for teams with
members). "Send message" appears only when the viewer is logged in, may write messages
(`MESSAGE_CREATE`), and the player can be a recipient: active, and not the viewer, so
nobody (an admin included) is offered to write to themselves. It is the main button,
unless the viewer can invite or edit the player (`UserController::show()`). A reply shows the
original message folded above the form.

`app_message_delete` renders a confirmation page with the fieldless, CSRF-protected
`MessageDeleteType` form; on submit it soft-deletes the viewer's copy and redirects to the
folder that copy was in (`app_message_folder`). The show page only links to it when the
viewer is granted `MESSAGE_DELETE` on the message.

The show page turns web addresses in the text into links
(`templates/components/user_text.html.twig`, `WebAddressSplitter`): an `http` or `https`
address on exactly the host and port of `DEFAULT_URI` opens in the same tab; any other
host, `www.` included, gets the external symbol, " (external, opens in a new tab)" for
screen readers, `target="_blank"` and `rel="noopener noreferrer"`. Trailing punctuation
and an unbalanced closing bracket stay outside the link. Everything else stays escaped
text; folder snippets and the quoted original in a reply stay plain
(rule "Addresses in written text are links" in `docs/design/daylight.md`).

### UnreadMessagesController (`src/Controller/UnreadMessagesController.php`)

| Route name           | Method   | Path                        | Permission                  |
|----------------------|----------|-----------------------------|-----------------------------|
| app_message_unread   | GET      | /messages/unread            | MESSAGE_VIEW                |

The unread count as JSON for the envelope in the header, `private, no-store`. Without a login it
answers 401 and does not lead to the forum's login. How the browser remembers the count is in
[frontend-stack.md](../infrastructure/frontend-stack.md#the-unread-count). A page on which the
viewer changes their own unread count must give the template `unreadInbox`, as
`app_message_list`, `app_message_folder`, and `app_message_show` do; otherwise the header keeps
the old number for up to 5 minutes.

## Voter rules

### MessageVoter (`src/Security/MessageVoter.php`)

This voter intentionally has NO admin bypass for privacy.

- Requires a logged-in user (no anonymous access).
- The user must hold the requested permission (`MESSAGE_VIEW`, `MESSAGE_CREATE`, `MESSAGE_DELETE`).
- **MESSAGE_VIEW / MESSAGE_DELETE**: additionally verifies the user is an actual recipient of the specific message by checking `MessageRecipientRepository` for a copy that is not soft-deleted.
- **MESSAGE_CREATE**: only checks the permission, no subject-level check.

This means even admins must be recipients to view or delete a specific message.

## Related files

- `src/Entity/MessageEntity.php`
- `src/Entity/MessageRecipientEntity.php`
- `src/Enum/MessageFolderEnum.php`
- `src/Enum/MessageStatusEnum.php`
- `src/Enum/PermissionEnum.php` (MESSAGE_VIEW, MESSAGE_CREATE, MESSAGE_DELETE)
- `src/Service/MessageService.php`
- `src/Controller/MessageController.php`, `src/Controller/UnreadMessagesController.php`
- `src/Security/MessageVoter.php`
- `src/Repository/MessageRepository.php`
- `src/Repository/MessageRecipientRepository.php`
- `src/Command/MaintenanceCommand.php` (`app:maintenance`, deletes messages nobody holds)
- `src/Form/Type/MessageEditType.php`
- `src/Form/Type/RecipientAutocompleteType.php`, `src/Form/Autocomplete/` (the "To" picker)
- `src/Form/Type/MessageDeleteType.php`

## See also

- [docs/domain/users.md](users.md) -- sender and recipient user entities
- [docs/domain/teams.md](teams.md) -- team-addressed messages expand to team members
- [docs/patterns/](../patterns/) -- voter patterns and privacy enforcement

## E-mail for private messages

Decided by the user on 2026-12-13, after nine roles had voted on drafts. A player turns it on
under "E-mail notifications" in the account menu, and only there.

1. **Opt-in, with a confirmed address.** The player enters an address, opens the link sent there,
   and says yes on the page behind it, logged in: after a typing mistake a stranger has the link.
   Opening the link changes nothing, since mail programs open links on their own. It works for 7
   days, once, and only the newest; an address not confirmed by then is deleted
   (`DeleteUnconfirmedEmailMessage`). After the login the player is back on that page, as on every other
   ([security-model.md](../architecture/security-model.md#after-the-login)). So the link to a
   message in an e-mail leads to the message, logged in or not.
2. **Nobody can flood a mailbox with links.** 3 a day per player and 3 per address, whoever
   asks, 5 minutes apart (`ConfirmationLinkLimit`, `config/packages/rate_limiter.yaml`). The day
   slides: after three links the next ones come back one by one, about every 8 hours from the
   end of that day. `name+tag@` counts as `name@`, and requests at the same moment wait for each
   other. Removing the address and entering it again resets nothing; the counters outlive it, so
   they hold a keyed hash of the address. The lock is a file, so it covers one server. The development website has no real
   limits: its e-mails go to Mailpit.
3. **Three kinds** (`MessageKindEnum`): messages to you, to your team, and automatic ones. A message
   without a one-time key is automatic, also when it carries a player's name
   (`MessageEntity::$isAutomatic`).
4. **After 30 minutes unread**, also while the player is on the website. Then everything else that
   waits goes along, so ten late match reports make one e-mail (`DueMessages`).
5. **One e-mail per conversation** until the player opens it: they read, delete, or answer that
   message or a later one. Answers count across messages the player has no copy of.
6. **Sender and subject, never the text.**
7. **Active accounts only**, checked when the e-mail is sent. The address goes when the account is
   disabled or deleted (`UserEntityListener`).
8. **No mail server, no e-mail** (`MailServer`): the menu entry is missing and the pages answer 404.
   The private message is sent all the same.

Turning off keeps the address, so one press turns it on again; "Remove address" deletes it. It is
kept for the player's convenience only: noticing a banned player by their address was considered
and dropped. The address is used for these e-mails alone, shown to nobody else, and never logged.
Every e-mail ends with a link that turns them off without a login; it also carries the headers for
the mail program's own button ([RFC 8058](https://www.rfc-editor.org/rfc/rfc8058)).

How it runs: `MessageService::createMessage()` announces `MessageCreatedEvent`;
`UnreadMessageEmailSubscriber` queues `SendUnreadMessagesEmailMessage` with a delay for each player
who has e-mails on. Its handler locks the player's `bzowl_user_email` row, decides what is due,
sends, and sets `MessageRecipientEntity::$emailedAt`, so several workers make one e-mail. E-mails go
straight to the mail server (`EmailNotificationMailer`): `MailerInterface` would put them into the
queue, address included. A server that does not answer is asked again every 10 minutes; a refusal
for good (5xx) is not repeated.

A mail server that hangs is waited for up to a minute per e-mail. These e-mails have a queue of
their own, after all others ([async-messaging.md](../architecture/async-messaging.md)).

Accepted: while an e-mail is being sent, its player's row is locked. If the mail server hangs just
then, "Turn off e-mails" or disabling that account can fail; trying again works. When an answer arrives while its conversation is silent, and the player then opens only
the older message, no e-mail tells of the answer alone. When the worker dies right after the mail
server took an e-mail, it comes twice.

