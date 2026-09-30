# How to Add a Voter

## When to use

Add a voter when you need entity-level authorization (e.g. "can this user edit this team?").
Voters are the only way to enforce per-object permissions in this project.
Every new domain area with access control needs its own voter.

Before adding an admin bypass, verify the domain has no privacy boundary like private
messages. `MessageVoter` intentionally has no admin bypass; do not copy
`AdminVoterTrait` into domains where admins must not see user-private data.

> **About the snippet below:** this is a minimal baseline. Real voters in `src/Security/`
> (e.g. `TeamVoter`, `MessageVoter`, `TeamInvitationVoter`) inject repositories and
> domain services to answer richer questions ("is this user on the team?", "is this
> message addressed to the user?"). Read the closest existing voter to your domain
> before copy-pasting this skeleton, and follow its style for dependencies.

## Files to create/modify

- `src/Enum/PermissionEnum.php` -- add new permission cases
- `src/Security/XxxVoter.php` -- the voter class
- `config/services.yaml` -- add view permissions to `$anonPermissions` if anonymous access is needed

## Step-by-step

### 1. Add permissions to PermissionEnum

Add new cases for each action on the entity. Follow the `XXX_ACTION` naming convention.

```php
// In src/Enum/PermissionEnum.php
// xxx permissions
case XXX_VIEW = 'allow_xxx_view';
case XXX_CREATE = 'allow_xxx_create';
case XXX_EDIT = 'allow_xxx_edit';
case XXX_DELETE = 'allow_xxx_delete';
```

### 2. Create the voter class

Voters live in `src/Security/` and extend Symfony's `Voter`.
Use `AnonVoterTrait` for anonymous permission checks when the domain supports anonymous
access. Use `AdminVoterTrait` only after confirming the domain allows admin bypass.

```php
<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\XxxEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class XxxVoter extends Voter
{
    use AnonVoterTrait;
    use AdminVoterTrait;

    public function __construct(
        protected array $anonPermissions,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!$subject instanceof XxxEntity) {
            return false;
        }

        return match ($attribute) {
            PermissionEnum::XXX_VIEW->value,
            PermissionEnum::XXX_EDIT->value,
            PermissionEnum::XXX_DELETE->value => true,
            default => false,
        };
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $user = $token->getUser();

        // View: check anon + user permissions via the trait
        if ($attribute === PermissionEnum::XXX_VIEW->value) {
            if (!$this->hasPermission($user, $attribute)) {
                $vote?->addReason(sprintf('The user does not have the "%s" permission.', $attribute));

                return false;
            }

            return true;
        }

        // Write operations require a logged-in user
        if (!$user instanceof UserEntity) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        // Admins bypass all checks
        if ($this->isAdmin($user)) {
            return true;
        }

        // Entity-specific authorization logic
        return match ($attribute) {
            PermissionEnum::XXX_EDIT->value,
            PermissionEnum::XXX_DELETE->value => $this->canManage($user, $subject, $vote),
            default => false,
        };
    }

    private function canManage(UserEntity $user, XxxEntity $xxx, ?Vote $vote): bool
    {
        // Example: only the owner can manage
        if ($xxx->owner?->id !== $user->id) {
            $vote?->addReason('Only the owner can manage this entity.');

            return false;
        }

        return true;
    }
}
```

### Explaining deny decisions

Since Symfony 8, `voteOnAttribute()` receives an optional `Vote` object. Call
`$vote?->addReason('...')` on every deny path, right before the `return false`, and pass
`$vote` into private helpers so each branch can name its own reason. The reasons show up
in the profiler's security panel and in `Access Denied.` exception messages, which makes
debugging failed checks much faster.

Rules of thumb:

- Always call it nullsafe (`$vote?->`) — the framework always passes a `Vote`, but unit
  tests that call `vote()` directly do not.
- Deny paths get reasons; grants stay silent.
- Use plain third-person sentences ("The user is not logged in.") and never include
  sensitive data — reasons can surface in logs and exception messages.
- Never write to `$vote->result` or `$vote->voter`; the base class and the access
  decision manager own those fields. The returned boolean stays the only decision.

### 3. Configure anonymous permissions (if needed)

If the entity should be viewable without login, add the view permission to `$anonPermissions`
in `config/services.yaml`:

```yaml
services:
    _defaults:
        bind:
            $anonPermissions:
                - !php/enum App\Enum\PermissionEnum::XXX_VIEW->value
                # ... existing permissions
```

### 4. Use the voter in controllers

```php
// Attribute-based (preferred for route-level checks)
#[IsGranted(PermissionEnum::XXX_EDIT->value, subject: 'xxxEntity')]

// Programmatic (for conditional UI logic)
$canEdit = $this->isGranted(PermissionEnum::XXX_EDIT->value, $xxxEntity);
```

## Verify

```bash
docker compose exec php bash -c './bin/phpunit tests/Security/' && make run-tests
```

## Checklist

- [ ] New permissions added to `PermissionEnum` with `allow_xxx_action` naming
- [ ] Voter is `final class` in `src/Security/`
- [ ] `AnonVoterTrait` is used when anonymous permissions are supported
- [ ] `AdminVoterTrait` is used only after confirming the domain allows admin bypass
- [ ] Constructor accepts `protected array $anonPermissions`
- [ ] `supports()` checks both subject type and attribute
- [ ] View permissions allow anonymous access via `hasPermission()`
- [ ] Admin bypass is in place before entity-specific logic
- [ ] Every deny path adds a reason via `$vote?->addReason()`
- [ ] Anonymous permissions added to `config/services.yaml` if needed
- [ ] Controller actions use `#[IsGranted]` with the new permissions

## See also

- [docs/architecture/security-model.md](../architecture/security-model.md)
- [docs/patterns/add-controller-action.md](add-controller-action.md)
- [docs/CONSTRAINTS.md](../CONSTRAINTS.md)
