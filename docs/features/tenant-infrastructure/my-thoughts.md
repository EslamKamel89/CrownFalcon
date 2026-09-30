# Future Direction: Core and Tenant Management

## Status and Scope

- This document records future architectural intent, not completed implementation.
- Do not change the current step or reorder the approved twelve-step infrastructure plan automatically.
- Plan this work separately after completing tenant infrastructure, unless explicitly instructed otherwise.
- Prefer simple implementations using the installed module package, Stancl Tenancy, Laravel, and Filament.

## Module Ownership

All application functionality belongs to a module.

Outside modules:

- Docker and Nginx.
- Shared application configuration.
- Minimal bootstrap code required to register and run modules.
- Environment-level verification tooling.

**Core** is mandatory and owns the shared foundation of the Business Operating System:

- Tenant identification, isolation, registry, and provisioning.
- Platform administration.
- Platform and tenant authentication, users, roles, and permissions.
- Shared settings and module coordination.
- Related commands, jobs, middleware, migrations, Filament resources, and tests.

Business modules such as Inventory, Purchasing, and Sales own their business features and depend on Core. Core coordinates the system; it does not absorb every business module.

## Database and Access Boundaries

Module location does not determine database ownership.

- **Central database:** platform accounts, tenant registry, domains, provisioning state, and global platform data.
- **Tenant database:** tenant users, roles, permissions, settings, and business records.
- Preserve the shared User model’s active-connection behavior; records and authentication remain separate.
- Keep platform management routes restricted to the platform domain and authorized platform administrators.
- Preserve database, session, cache, filesystem, and queue isolation during modularization.

## Tenant Schema

Add tenant tables only when their features require them.

| Tables                                      | Requirement                                       |
| ------------------------------------------- | ------------------------------------------------- |
| `users`                                     | Tenant authentication                             |
| `password_reset_tokens`                     | Database-backed tenant password reset, if enabled |
| Roles, permissions, and relationship tables | Tenant access management                          |
| Tenant settings tables                      | When settings storage is defined                  |
| `sessions`                                  | Not needed with Redis sessions                    |
| `cache`, `cache_locks`                      | Not needed with Redis cache and locks             |
| `jobs`                                      | Not needed with Redis queue transport             |
| `failed_jobs`, `job_batches`                | Remain central under the current configuration    |

Do not copy platform migration files wholesale. The default users migration also creates sessions, which tenants currently do not need.

When moving tenant migrations into Core:

- Configure Stancl’s migration paths.
- Update provisioning, migration commands, health checks, and tests consistently.
- Preserve migration identities so existing migrations do not run again accidentally.
- Apply new migrations to both existing and newly created tenants.

The current local provisioning command explicitly uses `database/migrations/tenant`; changing Stancl configuration alone is insufficient.

## Production Provisioning

The current creation command is intentionally local/testing-only.

Introduce a reusable Core provisioning operation for platform UI, commands, and background jobs. Do not simply remove the environment restriction.

Preserve:

- Separate tenant database and restricted login.
- pgvector and required tenant migrations.
- Safe repeated attempts and concurrent requests.
- Failure cleanup that preserves existing resources.

Add:

- Authorized access.
- Production credential handling.
- Provisioning status, failure reporting, and controlled retries.
- Initial tenant setup and readiness checks before access is enabled.

Reuse Stancl’s lifecycle and jobs where they satisfy these requirements. Avoid duplicating provisioning logic across entry points.

## Filament

- Use the existing platform panel for tenant management.
- Place its resources and supporting application code in Core.
- Configure module resource discovery explicitly.
- Have UI actions call the shared provisioning operation and display its status.
- Treat tenant-facing panels and tenant authentication as separate work.
- Basic module registration does not require implementing the full module activation system immediately.

## Migration and Verification Rules

- Move code incrementally; preserve behavior before adding features.
- Update namespaces, registration, discovery, migration paths, and test discovery together.
- Keep application tests with their owning modules; place shared application test support in Core.
- Run relevant regression tests after each move.
- When tenant users and permissions are introduced, revise tests that currently assert those tables are absent. Preserve the requirement that only intended tenant migrations run.
- Continue generating one complete implementation file at a time, followed by manual implementation, verification, and diff review.
