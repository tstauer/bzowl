# Request Lifecycle

How an HTTP request flows through the BZOWL application, traced end-to-end
using `TeamController::show()` as a concrete example.

## 1. Routing

Symfony's router matches the URL against attribute-based route definitions.

```php
#[Route('/teams/{id}/show', name: 'app_team_show')]
```

The `{id}` parameter is extracted from the URL and made available for
parameter conversion. Routes are defined directly on controller methods via
`#[Route]` attributes -- there are no YAML or XML route files.

## 2. Security: Attribute-Level Authorization

Before the controller method executes, the `#[IsGranted]` attribute triggers
the authorization system:

```php
#[IsGranted(PermissionEnum::TEAM_VIEW->value, subject: 'teamEntity')]
```

Because a `subject` is specified, Symfony's authorization checker asks all
registered voters whether the current user may perform `allow_team_view` on
the resolved `TeamEntity`.

### Voter Resolution

`TeamVoter` handles this request. It implements two key methods:

- **`supports()`** -- Returns `true` when the subject is a `TeamEntity` and the
  attribute is a recognized team permission string.
- **`voteOnAttribute()`** -- Performs the actual access decision:

| User type        | How access is decided                                                  |
|------------------|------------------------------------------------------------------------|
| Anonymous        | `AnonVoterTrait::hasPermission()` checks the `$anonPermissions` array  |
| Logged-in user   | `UserEntity::hasPermission()` checks the user's permissions JSON array |
| Admin            | `AdminVoterTrait::isAdmin()` grants automatic access                   |

The `$anonPermissions` array is injected from `config/services.yaml` and
defaults to `MATCH_VIEW`, `TEAM_VIEW`, and `USER_VIEW`.

## 3. Parameter Conversion

Symfony's `EntityValueResolver` (Doctrine Bridge) converts the `{id}` route
parameter into a `TeamEntity` instance by querying the database. The type-hint
on the controller argument drives this:

```php
public function show(TeamEntity $teamEntity): Response
```

If no entity is found for the given ID, a 404 response is returned
automatically before the controller body runs.

## 4. Controller Logic

The controller method is intentionally thin. It:

1. Checks if the team is deactivated (throws 404 if so)
2. Queries additional authorization for contextual UI flags (`canInvite`,
   `canJoin`, `canLeave`)
3. Delegates to `TeamService::getViewData()` which returns a `TeamViewData` DTO
4. Fetches pending invitations if the user has `TEAM_INVITATION_VIEW` permission
5. Passes all data to the template

```php
$team = $this->teamService->getViewData($teamEntity, true);
```

The `TeamViewData` DTO is a `final readonly class` with public constructor-promoted
properties. It contains only the data the template needs -- no entity references leak
into the view layer.

## 5. Template Rendering

The controller returns:

```php
return $this->render('pages/team/show.html.twig', [...]);
```

The template extends `base.html.twig`, which provides the site-wide layout,
navigation, and asset includes. Twig is the only templating engine in use.

Stimulus controllers handle any client-side interactivity. No inline JavaScript
or inline CSS is permitted (enforced by the CSP policy via Nelmio Security Bundle).

## Request Flow Diagram

```
Browser
  |
  v
Symfony Router  -->  #[Route('/teams/{id}/show')]
  |
  v
#[IsGranted]    -->  TeamVoter::supports() + voteOnAttribute()
  |
  v
EntityValueResolver  -->  TeamEntity from {id}
  |
  v
TeamController::show()
  |
  v
TeamService::getViewData()  -->  TeamViewData DTO
  |
  v
Twig: pages/team/show.html.twig  -->  HTTP 200 Response
```

## Key Files

| Purpose             | Path                                          |
|---------------------|-----------------------------------------------|
| Controller          | `src/Controller/TeamController.php`           |
| Security voter      | `src/Security/TeamVoter.php`                  |
| Service layer       | `src/Service/TeamService.php`                 |
| View DTO            | `src/Dto/TeamViewData.php`                    |
| Template            | `templates/pages/team/show.html.twig`         |
| Anonymous perms     | `config/services.yaml` (`$anonPermissions`)   |

## See Also

- [Security Model](security-model.md) -- Full authentication and authorization details
- [Database and Migrations](database-and-migrations.md) -- Entity conventions and Doctrine config
