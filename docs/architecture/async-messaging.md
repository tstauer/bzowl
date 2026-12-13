# Async Messaging

Symfony Messenger configuration, message/handler patterns, and domain events
in BZOWL.

## Transport Configuration

Configured in `config/packages/messenger.yaml`:

```yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                retry_strategy:
                    max_retries: 3
                    multiplier: 2
            email:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options:
                    queue_name: email
            failed: 'doctrine://default?queue_name=failed'
        routing:
            App\Message\InviteUserToTeamMessage: async
            App\Message\AcceptTeamInvitationMessage: sync
            App\Message\DeclineTeamInvitationMessage: sync
            App\Message\RevokeTeamInvitationMessage: async
            App\Message\ExpireTeamInvitationMessage: async
            App\Message\DeleteUnconfirmedEmailMessage: async
            App\Message\SendUnreadMessagesEmailMessage: email
```

- **Transport DSN:** Typically `doctrine://default?auto_setup=0` (the
  `messenger_messages` table must already exist)
- **E-mail transport:** e-mails to players wait in a queue of their own
  (`queue_name=email`). The worker names it last (`messenger:consume async email`) and
  empties `async` first, so a mail server that hangs holds up the other messages by one
  e-mail at most
- **Failed transport:** Separate Doctrine queue (`queue_name=failed`) for
  messages that exhaust all retries
- **Retry strategy:** Up to 3 retries with a 2x delay multiplier
- **Default bus:** `messenger.bus.default` (single bus architecture)

Symfony's built-in mailer and notifier messages are also routed to the async
transport. E-mails to players do not take that way: they would lie in the queue with the
address ([messaging.md](../domain/messaging.md#e-mail-for-private-messages)).

## Message Classes

All messages live in `src/Message/` and follow a strict pattern:

- `final readonly class` with scalar constructor-promoted properties
- Properties are entity **IDs** (integers), never entity objects
- No behavior or methods beyond the constructor

### Current Messages

| Class                            | Properties                                    |
|----------------------------------|-----------------------------------------------|
| `InviteUserToTeamMessage`        | `int $teamId`, `int $invitedUserId`, `int $inviterId` |
| `AcceptTeamInvitationMessage`    | `int $invitationId`, `int $userId`            |
| `DeclineTeamInvitationMessage`   | `int $invitationId`, `int $userId`            |
| `RevokeTeamInvitationMessage`    | `int $invitationId`, `int $revokerId`         |
| `ExpireTeamInvitationMessage`    | `int $invitationId`                           |

Something that is due at a known moment needs no search on a schedule: send the message at
once with a `DelayStamp`, and let the handler look whether it still applies.
`TeamInvitationExpirySubscriber` does this for the day an invitation expires.

### Why Scalar IDs Only

Messages are serialized to the database transport. Passing entity objects would:

1. Serialize stale state that may not match the DB when the handler runs
2. Create serialization issues with Doctrine proxy objects and lazy-loaded
   collections
3. Prevent the handler from seeing changes made between dispatch and handling

## Message Handlers

All handlers live in `src/MessageHandler/` and follow this pattern:

```php
#[AsMessageHandler]
final readonly class AcceptTeamInvitationMessageHandler
{
    public function __invoke(AcceptTeamInvitationMessage $message): void
    {
        // 1. Fetch entities from DB using IDs from the message
        // 2. Validate business rules
        // 3. Perform the operation
        // 4. Dispatch a domain event
    }
}
```

### Current Handlers

| Handler                                    | Handles                          |
|--------------------------------------------|----------------------------------|
| `InviteUserToTeamMessageHandler`           | `InviteUserToTeamMessage`        |
| `AcceptTeamInvitationMessageHandler`       | `AcceptTeamInvitationMessage`    |
| `DeclineTeamInvitationMessageHandler`      | `DeclineTeamInvitationMessage`   |
| `RevokeTeamInvitationMessageHandler`       | `RevokeTeamInvitationMessage`    |
| `ExpireTeamInvitationMessageHandler`       | `ExpireTeamInvitationMessage`    |
| `DeleteUnconfirmedEmailMessageHandler`     | `DeleteUnconfirmedEmailMessage`  |
| `SendUnreadMessagesEmailMessageHandler`    | `SendUnreadMessagesEmailMessage` |

### Handler Responsibilities

1. **Fetch fresh entities** from the database using the IDs in the message
2. **Validate business rules** (e.g., invitation still pending, user still eligible)
3. **Perform the state change** (e.g., add user to team, mark invitation accepted)
4. **Dispatch a domain event** via the event dispatcher for side effects

A refusal that a retry cannot change throws Messenger's
`UnrecoverableMessageHandlingException` (the invitation handlers that can refuse do): no retries, and
the message goes to the failed transport for the record. A plain `RuntimeException` is
retried three times first.

Sometimes the work of a message is already done: the same action sent twice (a double
click), or a message handled again. That is not a refusal. The handler logs it at info
level and returns without an event, so the failed transport holds only what an admin has
to look at. The invitation
handlers do this; [domain/teams.md](../domain/teams.md#async-messenger-messages) lists
what counts as done for each.

Several workers may run at once (`messenger:failed:retry` is one more), and the website
changes the same rows. The Doctrine transport hands each message to one worker only
(`SELECT … FOR UPDATE SKIP LOCKED`). A handler that changes a row another one may change
at the same moment takes a row lock in a transaction, reads again what it decides on, and
decides there:

1. Lock with `refresh($entity, LockMode::PESSIMISTIC_WRITE)` inside `wrapInTransaction()`.
   Always lock in the same order (the invitation handlers: team, then player), so two
   handlers never wait for each other in a circle.
2. Read the rest again after the lock: on MySQL the first plain read fixes what the
   transaction sees. A row that may be gone needs a query with `Query::HINT_REFRESH`
   (`TeamInvitationRepository::findFresh()`): `find()` returns the copy already loaded, and
   `refresh()` keeps it when the row is gone.
3. Return a refusal from the transaction and throw it afterwards: Doctrine closes the
   entity manager when the transaction throws.
4. Dispatch events after the transaction, so nothing is announced that was rolled back.

SQLite in the tests has no row locks, so the tests cannot show the waiting. They show the
decisions instead: load the entity, write the other worker's change straight to the
database, then run the handler (see `tests/MessageHandler/*DatabaseTest.php`).

A worker has no logged-in user, so `isGranted()` cannot answer there. A handler that checks
a permission asks the voter for the user in the message with
`UserAuthorizationCheckerInterface::isGrantedForUser()` instead of repeating the voter's
rule, so the website and the worker cannot disagree. `RevokeTeamInvitationMessageHandler`
does this and puts the voter's reasons into the exception message.

## Domain Events

Events live in `src/Event/` and represent completed domain actions:

| Event                              | Dispatched When                        |
|------------------------------------|----------------------------------------|
| `TeamInvitationCreatedEvent`       | A new invitation is created            |
| `TeamInvitationAcceptedEvent`      | A user accepts a team invitation       |
| `TeamInvitationDeclinedEvent`      | A user declines a team invitation      |
| `TeamInvitationRevokedEvent`       | The captain, a member with the revoke permission, or an admin revokes an invitation |
| `TeamInvitationExpiredEvent`       | An invitation expired without an answer |
| `TeamInvitationWithdrawnEvent`     | An accept finds the open invitation of a team deactivated meanwhile |
| `MessageCreatedEvent`              | A private message was stored (from `MessageService`, not a handler) |
| `TeamDeactivatedEvent`             | A team was deactivated (from `TeamService`, not a handler) |

## Event Subscribers

`TeamInvitationNotificationSubscriber` at
`src/Subscriber/TeamInvitationNotificationSubscriber.php` listens for all
invitation events and sends in-app notifications to relevant users
(e.g., notifying the team owner when an invitation is accepted, or the
player when an invitation was withdrawn).

`TeamInvitationCleanupSubscriber` at
`src/Subscriber/TeamInvitationCleanupSubscriber.php` deletes the open
invitations of a team when `TeamDeactivatedEvent` arrives.

## When to Use Async vs. Sync

| Use async messaging when...                  | Use direct service calls when...         |
|----------------------------------------------|------------------------------------------|
| The operation triggers notifications         | The response depends on the result       |
| The operation could be slow (email, API)     | The user needs immediate feedback        |
| Failure should not break the user's request  | The operation is simple CRUD             |
| Side effects can be eventually consistent    | Strong consistency is required           |

### Dispatch Example

In `TeamController`, invitations are dispatched to the message bus:

```php
$this->messageBus->dispatch(
    new AcceptTeamInvitationMessage($invitation->id, $user->id)
);
```

The controller can return a response immediately. The handler processes the
invitation asynchronously, and any notifications are sent as a side effect
of the domain event.

## Running the Worker

In development the Compose stack runs the worker as the `worker` service
(`compose.yml`), so async messages are handled as soon as the stack is up:

```bash
docker compose logs -f worker
```

A worker keeps the code it started with. The service ends every minute
(`--time-limit=60`) and its restart policy brings it back with the current
code; `docker compose restart worker` does so at once. To step through a
handler, see [Troubleshooting](../infrastructure/troubleshooting.md#step-debugging-a-handler).
Production runs the same command under a process supervisor, see
[Install](../operations/install.md#7-run-the-messenger-worker).

To inspect failed messages:

```bash
bin/console messenger:failed:show
bin/console messenger:failed:retry
```

## Key Files

| Purpose              | Path                                                     |
|----------------------|----------------------------------------------------------|
| Messenger config     | `config/packages/messenger.yaml`                         |
| Messages             | `src/Message/*.php`                                      |
| Handlers             | `src/MessageHandler/*.php`                               |
| Domain events        | `src/Event/TeamInvitation*Event.php`                     |
| Notification sub.    | `src/Subscriber/TeamInvitationNotificationSubscriber.php` |

## See Also

- [Security Model](security-model.md) -- How permissions apply to invitation operations
- [Database and Migrations](database-and-migrations.md) -- Doctrine transport table
- [Request Lifecycle](request-lifecycle.md) -- How controllers dispatch messages
