# BZFlag Integrations

All BZFlag-specific implementation code is isolated in `src/Integration/BZFlag/`.
New application code should depend on application-owned interfaces instead of BZFlag
protocol or API classes directly.

Current note: some existing controllers/services still import BZFlag integration classes
directly. Treat those imports as technical debt, not as a pattern to copy. If you touch
that area for feature work, prefer introducing an interface at the application boundary
and moving the direct integration dependency behind it.

## BZBB Authentication

Located in `src/Integration/BZFlag/Bzbb/`.

### BzbbAuthenticator

- File: `src/Integration/BZFlag/Bzbb/BzbbAuthenticator.php`
- Implements a custom Symfony security authenticator
- Validates authentication tokens against `https://my.bzflag.org/db/`
- Registered in `config/packages/security.yaml` under `custom_authenticator`

### BzbbApiService

- File: `src/Integration/BZFlag/Bzbb/BzbbApiService.php`
- HTTP client that communicates with the BZBB API
- Returns the player's BZID and group memberships
- Used by `BzbbAuthenticator` during the login flow

### Authentication Flow

1. User clicks "Login with BZFLAG"
2. Browser redirects to `my.bzflag.org` with a callback URL
3. BZBB redirects back with a token
4. `BzbbAuthenticator` calls `BzbbApiService` to validate the token
5. On success, a local `UserEntity` is looked up or created using the returned BZID

## BZFlag Server Protocol

Located at `src/Integration/BZFlag/Bzfutils.php`.

- Implements TCP-based binary protocol for querying live BZFlag game servers
- Parses BZFS protocol version 0221
- Retrieves: game style, server options, player counts, team scores

This service is used to display real-time server status on the site. It opens a short-lived
TCP connection, reads the binary header, and returns a structured result.

## Adding a New Integration

1. Create a new directory: `src/Integration/{Vendor}/`
2. Keep interfaces in the core domain if other services need to depend on the
   integration (dependency inversion)
3. Never add new direct imports of integration code in controllers or core services --
   program against an application-owned interface
4. Register services in `config/services.yaml` only if autowiring cannot resolve them

For application code, prefer this dependency direction:

```
src/Service/FeatureService.php
    depends on -> App\Service\Port\ExternalThingClientInterface

src/Integration/NewVendor/NewVendorClient.php
    implements -> App\Service\Port\ExternalThingClientInterface
```

Name the interface according to the capability the application needs, not the vendor
product. This keeps controllers and core services insulated from protocol details and
easier to test with stubs.

### Example Structure

```
src/Integration/
    BZFlag/
        Bzbb/
            BzbbAuthenticator.php
            BzbbApiService.php
        Bzfutils.php
    NewVendor/
        NewVendorClient.php
```

## See also

- [Docker and Environment](docker-and-environment.md) -- environment variables for API URLs
- [Testing Guide](testing-guide.md) -- `tests/Integration/` for authenticator tests
