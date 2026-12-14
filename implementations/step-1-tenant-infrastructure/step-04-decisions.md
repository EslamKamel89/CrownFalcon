# Step 4 Decisions

## Shared User model — accepted 2026-09-19

Use one `App\Models\User` model for platform and tenant users. Let it follow Laravel's default database connection, which Stancl switches when tenancy is initialized.

| Context | User records |
| --- | --- |
| Platform | Central database's `users` table |
| Tenant | The current tenant database's `users` table |

The model code is shared; user records remain separate. This decision does not introduce user synchronization or shared authentication across databases.

### Effect on Step 4

- Do not add `CentralConnection` or a fixed central connection to `User`. If already added from the generated instructions, remove the trait import and its usage.
- Replace the generated verification expectation that `User` stays central inside tenant requests. Verify `(new User)->getConnection()->getName()` is `tenant` during a tenant request and `central` during a platform request. Do not assert `getConnectionName()` directly: a model using the default connection may return `null` from that method.
- Keep platform routes and the admin panel restricted to the platform domain. Keep the tenant registry and current platform session, cache, and queue storage explicitly central.
- Keep Step 4 tenant routes stateless. Tenant user tables and authentication remain for their planned milestone. Initialize tenancy before tenant authentication and establish session isolation before enabling tenant login.

This decision supersedes the central-only `User` instructions and assertions in [the Step 4 implementation](step-04-connect-tenant-subdomains-to-databases.md). It does not mark Step 4 complete or apply application changes.
